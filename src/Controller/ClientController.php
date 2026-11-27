<?php

namespace App\Controller;

use App\Client\ClientFilter;
use App\Entity\Client;
use App\Form\ClientType;
use App\Form\NewClientType;
use App\Form\NewProjectType;
use App\Project\NewProject;
use App\Repository\ClientActivityRepository;
use App\Repository\ClientRepository;
use App\Repository\ProjectRepository;
use App\Security\Voter\ClientVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Serializer\Normalizer\BackedEnumNormalizer;

/**
 * Client management, open to every logged-in user; only deletion is reserved to admins (ClientVoter),
 * and refused while the client has projects.
 * History and audit columns are handled by App\Doctrine\ClientAuditListener on flush.
 */
#[Route('/clients', name: 'client_')]
final class ClientController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ClientRepository $clients,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(
        // An unknown status (hand-edited URL) shows every status instead of a 404
        #[MapQueryString(serializationContext: [BackedEnumNormalizer::ALLOW_INVALID_VALUES => true])]
        ClientFilter $filter = new ClientFilter(),
    ): Response {
        return $this->renderIndex($filter, $this->createNewForm(new Client()), newDialogOpen: false);
    }

    /**
     * The creation form lives in a dialog of the list page: on GET (direct link) or after a
     * validation error, the list is rendered with the dialog already open.
     */
    #[Route('/nouveau', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $client = new Client();
        $form = $this->createNewForm($client);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($client);
            $this->entityManager->flush();
            $this->addFlash('success', \sprintf('Client « %s » créé. Complète ses coordonnées quand tu les as.', $client->getName()));

            return $this->redirectToRoute('client_show', ['id' => $client->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->renderIndex(new ClientFilter(), $form, newDialogOpen: true);
    }

    #[Route('/{id}', name: 'show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Client $client, ClientActivityRepository $activities, ProjectRepository $projects): Response
    {
        return $this->render('client/show.html.twig', [
            'client' => $client,
            'activities' => $activities->findTimeline($client),
            'projects' => $projects->findByClient($client),
            'new_project_form' => $this->createForm(NewProjectType::class, new NewProject($client), [
                'action' => $this->generateUrl('project_new', ['client' => $client->getId()]),
                'fixed_client' => true,
            ]),
        ]);
    }

    #[Route('/{id}/modifier', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, Client $client): Response
    {
        $form = $this->createForm(ClientType::class, $client);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();
            $this->addFlash('success', 'Client enregistré.');

            return $this->redirectToRoute('client_show', ['id' => $client->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('client/edit.html.twig', ['client' => $client, 'form' => $form]);
    }

    #[Route('/{id}/archiver', name: 'archive', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(new Expression('"client-archive-" ~ args["client"].getId()'))]
    public function archive(Client $client): Response
    {
        $client->archive($this->clock->now());
        $this->entityManager->flush();
        $this->addFlash('success', \sprintf('Client « %s » archivé. Il n’apparaît plus dans la liste, sauf si tu affiches les archivés.', $client->getName()));

        return $this->redirectToRoute('client_show', ['id' => $client->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/desarchiver', name: 'restore', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(new Expression('"client-archive-" ~ args["client"].getId()'))]
    public function restore(Client $client): Response
    {
        $client->restore();
        $this->entityManager->flush();
        $this->addFlash('success', \sprintf('Client « %s » désarchivé.', $client->getName()));

        return $this->redirectToRoute('client_show', ['id' => $client->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/supprimer', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(ClientVoter::DELETE, 'client')]
    #[IsCsrfTokenValid(new Expression('"client-delete-" ~ args["client"].getId()'))]
    public function delete(Client $client): Response
    {
        // The database refuses it too (project.client_id has no ON DELETE action)
        if (!$client->getProjects()->isEmpty()) {
            $this->addFlash('warning', \sprintf('Le client « %s » a des projets : il ne peut pas être supprimé. Archive-le plutôt.', $client->getName()));

            return $this->redirectToRoute('client_show', ['id' => $client->getId()], Response::HTTP_SEE_OTHER);
        }

        $name = $client->getName();
        $this->entityManager->remove($client);
        $this->entityManager->flush();
        $this->addFlash('success', \sprintf('Client « %s » supprimé, avec son historique.', $name));

        return $this->redirectToRoute('client_index', status: Response::HTTP_SEE_OTHER);
    }

    /**
     * @param FormInterface<Client> $newForm
     */
    private function renderIndex(ClientFilter $filter, FormInterface $newForm, bool $newDialogOpen): Response
    {
        return $this->render('client/index.html.twig', [
            'clients' => $this->clients->findByFilter($filter),
            'filter' => $filter,
            'has_clients' => $this->clients->count() > 0,
            'new_form' => $newForm,
            'new_dialog_open' => $newDialogOpen,
        ]);
    }

    /**
     * @return FormInterface<Client>
     */
    private function createNewForm(Client $client): FormInterface
    {
        return $this->createForm(NewClientType::class, $client, ['action' => $this->generateUrl('client_new')]);
    }
}
