<?php

namespace App\Controller\Admin;

use App\Entity\User;
use App\Form\InviteUserType;
use App\Repository\UserRepository;
use App\Security\Voter\UserVoter;
use App\User\InvitationManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/utilisateurs', name: 'admin_user_')]
#[IsGranted(User::ROLE_ADMIN)]
final class UserController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly InvitationManager $invitations,
        private readonly UserRepository $users,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->renderIndex($this->createInviteForm(new User()), inviteDialogOpen: false);
    }

    /**
     * The invitation form lives in a dialog of the list page: on GET (direct link) or after a
     * validation error, the list is rendered with the dialog already open.
     */
    #[Route('/inviter', name: 'invite', methods: ['GET', 'POST'])]
    public function invite(Request $request): Response
    {
        $user = new User();
        $form = $this->createInviteForm($user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->invitations->invite($user);
            $this->addFlash('success', \sprintf('Invitation envoyée à %s.', $user->getUserIdentifier()));

            return $this->redirectToRoute('admin_user_index', status: Response::HTTP_SEE_OTHER);
        }

        return $this->renderIndex($form, inviteDialogOpen: true);
    }

    #[Route('/{id}/renvoyer-invitation', name: 'resend_invitation', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(UserVoter::MANAGE, 'user')]
    #[IsCsrfTokenValid(new Expression('"user-action-" ~ args["user"].getId()'))]
    public function resendInvitation(User $user): Response
    {
        if (!$user->isInvitationPending()) {
            $this->addFlash('warning', 'Ce compte est déjà actif : il n’a pas besoin d’invitation.');
        } else {
            $this->invitations->resend($user);
            $this->addFlash('success', \sprintf('Nouvelle invitation envoyée à %s. L’ancien lien ne fonctionne plus.', $user->getUserIdentifier()));
        }

        return $this->redirectToRoute('admin_user_index', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/role', name: 'toggle_admin', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(UserVoter::MANAGE, 'user')]
    #[IsCsrfTokenValid(new Expression('"user-action-" ~ args["user"].getId()'))]
    public function toggleAdmin(User $user): Response
    {
        $user->setAdmin(!$user->isAdmin());
        $this->entityManager->flush();

        $this->addFlash('success', $user->isAdmin()
            ? \sprintf('%s est maintenant administrateur.', $user->getUserIdentifier())
            : \sprintf('%s n’est plus administrateur.', $user->getUserIdentifier()));

        return $this->redirectToRoute('admin_user_index', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/activation', name: 'toggle_enabled', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(UserVoter::MANAGE, 'user')]
    #[IsCsrfTokenValid(new Expression('"user-action-" ~ args["user"].getId()'))]
    public function toggleEnabled(User $user): Response
    {
        $user->setEnabled(!$user->isEnabled());
        $this->entityManager->flush();

        $this->addFlash('success', $user->isEnabled()
            ? \sprintf('Compte de %s réactivé.', $user->getUserIdentifier())
            : \sprintf('Compte de %s désactivé : la personne est déconnectée et ne peut plus se connecter.', $user->getUserIdentifier()));

        return $this->redirectToRoute('admin_user_index', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/supprimer', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(UserVoter::MANAGE, 'user')]
    #[IsCsrfTokenValid(new Expression('"user-delete-" ~ args["user"].getId()'))]
    public function delete(User $user): Response
    {
        $email = $user->getUserIdentifier();
        $this->entityManager->remove($user);
        $this->entityManager->flush();

        $this->addFlash('success', \sprintf('Compte de %s supprimé.', $email));

        return $this->redirectToRoute('admin_user_index', status: Response::HTTP_SEE_OTHER);
    }

    /**
     * @param FormInterface<User> $inviteForm
     */
    private function renderIndex(FormInterface $inviteForm, bool $inviteDialogOpen): Response
    {
        return $this->render('admin/user/index.html.twig', [
            'users' => $this->users->findBy([], ['email' => 'ASC']),
            'now' => $this->clock->now(),
            'invite_form' => $inviteForm,
            'invite_dialog_open' => $inviteDialogOpen,
        ]);
    }

    /**
     * @return FormInterface<User>
     */
    private function createInviteForm(User $user): FormInterface
    {
        return $this->createForm(InviteUserType::class, $user, ['action' => $this->generateUrl('admin_user_invite')]);
    }
}
