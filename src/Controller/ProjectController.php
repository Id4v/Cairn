<?php

namespace App\Controller;

use App\Entity\Client;
use App\Entity\Contact;
use App\Entity\ContactPhone;
use App\Entity\Project;
use App\Entity\ProjectNote;
use App\Form\AddProjectContactType;
use App\Form\NewProjectType;
use App\Form\ProjectNoteType;
use App\Form\ProjectTagsType;
use App\Form\ProjectType;
use App\Form\QuickContactType;
use App\Project\NewProject;
use App\Project\ProjectFilter;
use App\Repository\ClientRepository;
use App\Repository\ProjectActivityRepository;
use App\Repository\ProjectRepository;
use App\Repository\TagRepository;
use App\Security\Voter\ProjectVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Serializer\Normalizer\BackedEnumNormalizer;

/**
 * Project management, open to every logged-in user; only deletion is reserved to admins (ProjectVoter).
 * History and audit columns are handled by App\Doctrine\ProjectAuditListener on flush.
 */
#[Route('/projets', name: 'project_')]
final class ProjectController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProjectRepository $projects,
        private readonly ClientRepository $clients,
        private readonly ProjectActivityRepository $activities,
        private readonly TagRepository $tags,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(
        // An unknown status (hand-edited URL) shows every status instead of a 404
        #[MapQueryString(serializationContext: [BackedEnumNormalizer::ALLOW_INVALID_VALUES => true])]
        ProjectFilter $filter = new ProjectFilter(),
    ): Response {
        return $this->renderIndex($filter, $this->createNewForm(new NewProject()), newDialogOpen: false);
    }

    /**
     * The creation form lives in a dialog of the list page (and of the client page, with
     * `?client={id}`): on GET (direct link) or after a validation error, the list is rendered with
     * the dialog already open.
     */
    #[Route('/nouveau', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request, #[MapQueryParameter(name: 'client')] ?int $clientId = null): Response
    {
        $client = $clientId !== null ? $this->clients->find($clientId) : null;
        $data = new NewProject($client);
        $form = $this->createNewForm($data, $client);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $project = $data->toProject();
            $this->entityManager->persist($project);
            $this->entityManager->flush();
            $this->addFlash('success', \sprintf('Projet « %s » créé. Ajoute sa description et ses contacts quand tu les as.', $project->getName()));

            return $this->redirectToRoute('project_show', ['id' => $project->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->renderIndex(new ProjectFilter(), $form, newDialogOpen: true, fixedClient: $client);
    }

    #[Route('/{id}', name: 'show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Project $project): Response
    {
        return $this->renderShow($project);
    }

    /**
     * Saves the tags chosen on the project page (created on the fly when new); on error, the page
     * is rendered again with the field.
     */
    #[Route('/{id}/tags', name: 'tags', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function updateTags(Request $request, Project $project): Response
    {
        $form = $this->createTagsForm($project);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();
            $this->addFlash('success', 'Tags enregistrés.');

            return $this->redirect($this->generateUrl('project_show', ['id' => $project->getId()]).'#tags', Response::HTTP_SEE_OTHER);
        }

        return $this->renderShow($project, tagsForm: $form);
    }

    /**
     * Adds a note from the form of the project page; on error, the page is rendered again with it.
     */
    #[Route('/{id}/notes', name: 'note_new', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function addNote(Request $request, Project $project): Response
    {
        $note = new ProjectNote($project);
        $form = $this->createNoteForm($note);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $project->getNotes()->add($note);
            $this->entityManager->persist($note);
            $this->entityManager->flush();
            $this->addFlash('success', 'Note ajoutée.');

            return $this->redirect($this->generateUrl('project_show', ['id' => $project->getId()]).'#notes', Response::HTTP_SEE_OTHER);
        }

        return $this->renderShow($project, noteForm: $form);
    }

    /**
     * Creates a contact of the client from the "Ajouter un contact" dialog of the project page and
     * adds it to the project; on error, the page is rendered again with the dialog open.
     */
    #[Route('/{id}/contacts/creer', name: 'contact_create', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function createContact(Request $request, Project $project): Response
    {
        $client = $project->getClient();
        $contact = new Contact($client);
        $form = $this->createContactForm($project, $contact);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $phone = trim((string) $form->get('phone')->getData());
            if ($phone !== '') {
                $contact->addPhone((new ContactPhone())->setNumber($phone));
            }
            $client->getContacts()->add($contact);
            $this->entityManager->persist($contact);
            $project->addContact($contact);
            if ($form->get('primary')->getData() === true) {
                $project->setPrimaryContact($contact);
            }
            $this->entityManager->flush();
            $this->addFlash('success', \sprintf('Contact %s ajouté au projet et au client %s.', $contact->getFullName(), $client->getName()));

            return $this->redirect($this->generateUrl('project_show', ['id' => $project->getId()]).'#contacts', Response::HTTP_SEE_OTHER);
        }

        return $this->renderShow($project, contactForm: $form);
    }

    #[Route('/{id}/modifier', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, Project $project): Response
    {
        $form = $this->createForm(ProjectType::class, $project);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();
            $this->addFlash('success', 'Projet enregistré.');

            return $this->redirectToRoute('project_show', ['id' => $project->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('project/edit.html.twig', ['project' => $project, 'form' => $form]);
    }

    #[Route('/{id}/archiver', name: 'archive', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(new Expression('"project-archive-" ~ args["project"].getId()'))]
    public function archive(Project $project): Response
    {
        $project->archive($this->clock->now());
        $this->entityManager->flush();
        $this->addFlash('success', \sprintf('Projet « %s » archivé. Il n’apparaît plus dans la liste, sauf si tu affiches les archivés.', $project->getName()));

        return $this->redirectToRoute('project_show', ['id' => $project->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/desarchiver', name: 'restore', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(new Expression('"project-archive-" ~ args["project"].getId()'))]
    public function restore(Project $project): Response
    {
        $project->restore();
        $this->entityManager->flush();
        $this->addFlash('success', \sprintf('Projet « %s » désarchivé.', $project->getName()));

        return $this->redirectToRoute('project_show', ['id' => $project->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/supprimer', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(ProjectVoter::DELETE, 'project')]
    #[IsCsrfTokenValid(new Expression('"project-delete-" ~ args["project"].getId()'))]
    public function delete(Project $project): Response
    {
        $name = $project->getName();
        $client = $project->getClient();
        $client->getProjects()->removeElement($project);
        $this->entityManager->remove($project);
        $this->entityManager->flush();
        $this->addFlash('success', \sprintf('Projet « %s » supprimé, avec son historique. L’historique du client garde la trace de la suppression.', $name));

        return $this->redirectToRoute('project_index', status: Response::HTTP_SEE_OTHER);
    }

    /**
     * The project page, with the forms it contains; the one given was submitted with errors.
     *
     * @param FormInterface<ProjectNote>|null $noteForm
     * @param FormInterface<Project>|null     $tagsForm
     * @param FormInterface<Contact>|null     $contactForm
     */
    private function renderShow(Project $project, ?FormInterface $noteForm = null, ?FormInterface $tagsForm = null, ?FormInterface $contactForm = null): Response
    {
        $invalid = $noteForm !== null || $tagsForm !== null || $contactForm !== null;

        return $this->render('project/show.html.twig', [
            'project' => $project,
            'activities' => $this->activities->findTimeline($project),
            'add_contact_form' => $this->createForm(AddProjectContactType::class, null, [
                'project' => $project,
                'action' => $this->generateUrl('project_contact_add', ['projectId' => $project->getId()]),
            ]),
            'note_form' => $noteForm ?? $this->createNoteForm(new ProjectNote($project)),
            'tags_form' => $tagsForm ?? $this->createTagsForm($project),
            'contact_form' => $contactForm ?? $this->createContactForm($project, new Contact($project->getClient())),
        ], new Response(status: $invalid ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /**
     * @return FormInterface<Contact>
     */
    private function createContactForm(Project $project, Contact $contact): FormInterface
    {
        return $this->createForm(QuickContactType::class, $contact, [
            'action' => $this->generateUrl('project_contact_create', ['id' => $project->getId()]),
        ]);
    }

    /**
     * @return FormInterface<Project>
     */
    private function createTagsForm(Project $project): FormInterface
    {
        return $this->createForm(ProjectTagsType::class, $project, [
            'action' => $this->generateUrl('project_tags', ['id' => $project->getId()]),
        ]);
    }

    /**
     * @return FormInterface<ProjectNote>
     */
    private function createNoteForm(ProjectNote $note): FormInterface
    {
        return $this->createForm(ProjectNoteType::class, $note, [
            'action' => $this->generateUrl('project_note_new', ['id' => $note->getProject()->getId()]),
        ]);
    }

    /**
     * @param FormInterface<NewProject> $newForm
     */
    private function renderIndex(ProjectFilter $filter, FormInterface $newForm, bool $newDialogOpen, ?Client $fixedClient = null): Response
    {
        return $this->render('project/index.html.twig', [
            'projects' => $this->projects->findByFilter($filter),
            'filter' => $filter,
            'filter_clients' => $this->clients->findWithProjects(),
            'filter_tags' => $this->tags->findUsed(),
            'has_projects' => $this->projects->count() > 0,
            'new_form' => $newForm,
            'new_dialog_open' => $newDialogOpen,
            'fixed_client' => $fixedClient,
        ]);
    }

    /**
     * @return FormInterface<NewProject>
     */
    private function createNewForm(NewProject $data, ?Client $fixedClient = null): FormInterface
    {
        return $this->createForm(NewProjectType::class, $data, [
            'action' => $this->generateUrl('project_new', $fixedClient !== null ? ['client' => $fixedClient->getId()] : []),
            'fixed_client' => $fixedClient !== null,
        ]);
    }
}
