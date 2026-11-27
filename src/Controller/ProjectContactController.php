<?php

namespace App\Controller;

use App\Entity\Contact;
use App\Entity\ContactPhone;
use App\Entity\Project;
use App\Form\AddProjectContactType;
use App\Form\ContactType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/**
 * Contacts of a project, chosen among the contacts of its client, open to every logged-in user.
 * A contact created here is a contact of the client, added to the project. The history is recorded
 * by App\Doctrine\ProjectAuditListener (and ClientAuditListener for the new contact) on flush.
 */
#[Route('/projets/{projectId}/contacts', name: 'project_contact_', requirements: ['projectId' => '\d+'])]
final class ProjectContactController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    #[Route('', name: 'add', methods: ['POST'])]
    public function add(Request $request, #[MapEntity(id: 'projectId')] Project $project): Response
    {
        $form = $this->createForm(AddProjectContactType::class, null, ['project' => $project]);
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            $this->addFlash('warning', 'Ce contact ne peut pas être ajouté au projet. Choisis une personne en poste chez le client.');

            return $this->redirectToProject($project);
        }

        /** @var Contact $contact */
        $contact = $form->get('contact')->getData();
        $project->addContact($contact);
        $this->entityManager->flush();
        $this->addFlash('success', \sprintf('Contact %s ajouté au projet.', $contact->getFullName()));

        return $this->redirectToProject($project);
    }

    /**
     * Creates a contact of the client and adds it to the project in one go.
     */
    #[Route('/nouveau', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request, #[MapEntity(id: 'projectId')] Project $project): Response
    {
        $client = $project->getClient();
        $contact = new Contact($client);
        // One empty row, so the first number can be typed without JavaScript
        $contact->addPhone(new ContactPhone());

        $form = $this->createForm(ContactType::class, $contact, [
            'primary_label' => 'Contact principal du projet',
            'primary_help' => 'La personne à joindre en premier pour ce projet. Cocher ici remplace l’actuelle.',
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($contact);
            $project->addContact($contact);
            if ($form->get('primary')->getData() === true) {
                $project->setPrimaryContact($contact);
            }
            $this->entityManager->flush();
            $this->addFlash('success', \sprintf('Contact %s ajouté au projet et au client %s.', $contact->getFullName(), $client->getName()));

            return $this->redirectToProject($project);
        }

        return $this->render('contact/form.html.twig', [
            'client' => $client,
            'contact' => $contact,
            'form' => $form,
            'back_url' => $this->generateUrl('project_show', ['id' => $project->getId()]).'#contacts',
            'back_label' => $project->getName(),
            'intro' => \sprintf('La personne est ajoutée aux contacts du client %s, puis au projet.', $client->getName()),
            'submit_label' => 'Ajouter au projet',
        ]);
    }

    /**
     * Makes the contact the primary contact of the project, or stops it being so.
     */
    #[Route('/{id}/principal', name: 'toggle_primary', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(new Expression('"project-contact-primary-" ~ args["project"].getId() ~ "-" ~ args["contact"].getId()'))]
    public function togglePrimary(#[MapEntity(id: 'projectId')] Project $project, Contact $contact): Response
    {
        $this->assertOnProject($project, $contact);

        if ($project->isPrimaryContact($contact)) {
            $project->setPrimaryContact(null);
            $this->addFlash('success', \sprintf('%s n’est plus le contact principal du projet.', $contact->getFullName()));
        } elseif ($contact->hasLeft()) {
            $this->addFlash('warning', \sprintf('%s a quitté l’entreprise : choisis une personne en poste comme contact principal.', $contact->getFullName()));

            return $this->redirectToProject($project);
        } else {
            $project->setPrimaryContact($contact);
            $this->addFlash('success', \sprintf('%s est maintenant le contact principal du projet.', $contact->getFullName()));
        }
        $this->entityManager->flush();

        return $this->redirectToProject($project);
    }

    /**
     * Takes the contact off the project; it stays a contact of the client.
     */
    #[Route('/{id}/retirer', name: 'remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(new Expression('"project-contact-remove-" ~ args["project"].getId() ~ "-" ~ args["contact"].getId()'))]
    public function remove(#[MapEntity(id: 'projectId')] Project $project, Contact $contact): Response
    {
        $this->assertOnProject($project, $contact);

        $project->removeContact($contact);
        $this->entityManager->flush();
        $this->addFlash('success', \sprintf('Contact %s retiré du projet. La personne reste dans les contacts du client.', $contact->getFullName()));

        return $this->redirectToProject($project);
    }

    private function assertOnProject(Project $project, Contact $contact): void
    {
        if (!$project->hasContact($contact)) {
            throw new NotFoundHttpException('This contact is not on the project.');
        }
    }

    private function redirectToProject(Project $project): Response
    {
        return $this->redirect($this->generateUrl('project_show', ['id' => $project->getId()]).'#contacts', Response::HTTP_SEE_OTHER);
    }
}
