<?php

namespace App\Controller;

use App\Entity\ProjectNote;
use App\Form\ProjectNoteType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/**
 * Editing and deleting the notes of a project, open to every logged-in user (notes are added from
 * the project page, see ProjectController::addNote()). The history is recorded by
 * App\Doctrine\ProjectAuditListener on flush.
 */
#[Route('/projets/{projectId}/notes', name: 'project_note_', requirements: ['projectId' => '\d+'])]
final class ProjectNoteController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    #[Route('/{id}/modifier', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        #[MapEntity(expr: 'repository.findOneBy({"id": id, "project": projectId})')] ProjectNote $note,
    ): Response {
        // In place on the project page (Turbo Frame), or on a page of its own without JavaScript
        $inFrame = $request->headers->has('Turbo-Frame');
        $form = $this->createForm(ProjectNoteType::class, $note, [
            'content_label' => $inFrame ? 'Modifier la note' : 'Note',
            'rows' => $inFrame ? 5 : 10,
            // Explicit: inside the frame, a form without action would post to the project page
            'action' => $this->generateUrl('project_note_edit', ['projectId' => $note->getProject()->getId(), 'id' => $note->getId()]),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();
            // A frame only keeps the note from the page it loads: a flash would be consumed unseen
            if (!$inFrame) {
                $this->addFlash('success', 'Note enregistrée.');
            }

            return $this->redirectToNotes($note);
        }

        return $this->render('project/note_edit.html.twig', ['note' => $note, 'project' => $note->getProject(), 'form' => $form]);
    }

    #[Route('/{id}/supprimer', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(new Expression('"project-note-delete-" ~ args["note"].getId()'))]
    public function delete(#[MapEntity(expr: 'repository.findOneBy({"id": id, "project": projectId})')] ProjectNote $note): Response
    {
        $note->getProject()->getNotes()->removeElement($note);
        $this->entityManager->remove($note);
        $this->entityManager->flush();
        $this->addFlash('success', 'Note supprimée. L’historique du projet garde la trace de la suppression.');

        return $this->redirectToNotes($note);
    }

    private function redirectToNotes(ProjectNote $note): Response
    {
        return $this->redirect($this->generateUrl('project_show', ['id' => $note->getProject()->getId()]).'#notes', Response::HTTP_SEE_OTHER);
    }
}
