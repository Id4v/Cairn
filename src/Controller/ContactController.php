<?php

namespace App\Controller;

use App\Entity\Client;
use App\Entity\Contact;
use App\Entity\ContactPhone;
use App\Form\ContactType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/**
 * Contacts of a client, open to every logged-in user. They are listed on the client page; the
 * history is recorded by App\Doctrine\ClientAuditListener on flush.
 */
#[Route('/clients/{clientId}/contacts', name: 'contact_', requirements: ['clientId' => '\d+'])]
final class ContactController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    #[Route('/nouveau', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request, #[MapEntity(id: 'clientId')] Client $client): Response
    {
        $contact = new Contact($client);
        // One empty row, so the first number can be typed without JavaScript
        $contact->addPhone(new ContactPhone());

        $form = $this->createForm(ContactType::class, $contact);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->applyPrimary($form, $contact);
            $this->entityManager->persist($contact);
            $this->entityManager->flush();
            $this->addFlash('success', \sprintf('Contact %s ajouté.', $contact->getFullName()));

            return $this->redirectToClient($client);
        }

        return $this->render('contact/form.html.twig', ['client' => $client, 'contact' => $contact, 'form' => $form]);
    }

    #[Route('/{id}/modifier', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        #[MapEntity(expr: 'repository.findOneBy({"id": id, "client": clientId})')] Contact $contact,
    ): Response {
        if ($contact->getPhones()->isEmpty()) {
            $contact->addPhone(new ContactPhone());
        }

        $form = $this->createForm(ContactType::class, $contact, ['primary' => $contact->getClient()->isPrimaryContact($contact)]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->applyPrimary($form, $contact);
            $this->entityManager->flush();
            $this->addFlash('success', \sprintf('Contact %s enregistré.', $contact->getFullName()));

            return $this->redirectToClient($contact->getClient());
        }

        return $this->render('contact/form.html.twig', ['client' => $contact->getClient(), 'contact' => $contact, 'form' => $form]);
    }

    /**
     * Makes the contact the primary contact of its client, or stops it being so (one-click action
     * of the client page).
     */
    #[Route('/{id}/principal', name: 'toggle_primary', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(new Expression('"contact-primary-" ~ args["contact"].getId()'))]
    public function togglePrimary(#[MapEntity(expr: 'repository.findOneBy({"id": id, "client": clientId})')] Contact $contact): Response
    {
        $client = $contact->getClient();

        if ($client->isPrimaryContact($contact)) {
            $client->setPrimaryContact(null);
            $this->addFlash('success', \sprintf('%s n’est plus le contact principal.', $contact->getFullName()));
        } elseif ($contact->hasLeft()) {
            $this->addFlash('warning', \sprintf('%s a quitté l’entreprise : choisis une personne en poste comme contact principal.', $contact->getFullName()));

            return $this->redirectToClient($client);
        } else {
            $client->setPrimaryContact($contact);
            $this->addFlash('success', \sprintf('%s est maintenant le contact principal.', $contact->getFullName()));
        }
        $this->entityManager->flush();

        return $this->redirectToClient($client);
    }

    #[Route('/{id}/supprimer', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(new Expression('"contact-delete-" ~ args["contact"].getId()'))]
    public function delete(#[MapEntity(expr: 'repository.findOneBy({"id": id, "client": clientId})')] Contact $contact): Response
    {
        $client = $contact->getClient();
        $name = $contact->getFullName();
        // Explicitly, so the histories say the client and its projects no longer have this contact
        if ($client->isPrimaryContact($contact)) {
            $client->setPrimaryContact(null);
        }
        foreach ($contact->getProjects()->toArray() as $project) {
            $project->removeContact($contact);
        }
        $this->entityManager->remove($contact);
        $this->entityManager->flush();
        $this->addFlash('success', \sprintf('Contact %s supprimé. Sa trace reste dans l’historique.', $name));

        return $this->redirectToClient($client);
    }

    /**
     * @param FormInterface<Contact> $form
     */
    private function applyPrimary(FormInterface $form, Contact $contact): void
    {
        $client = $contact->getClient();
        $primary = $form->get('primary')->getData() === true;

        if ($primary) {
            $client->setPrimaryContact($contact);
        } elseif ($client->isPrimaryContact($contact)) {
            $client->setPrimaryContact(null);
        }
    }

    private function redirectToClient(Client $client): Response
    {
        return $this->redirect($this->generateUrl('client_show', ['id' => $client->getId()]).'#contacts', Response::HTTP_SEE_OTHER);
    }
}
