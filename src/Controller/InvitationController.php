<?php

namespace App\Controller;

use App\Form\SetPasswordType;
use App\User\InvitationManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class InvitationController extends AbstractController
{
    #[Route('/invitation/{token}', name: 'app_invitation_accept', requirements: ['token' => '[a-f0-9]{64}'], methods: ['GET', 'POST'])]
    public function accept(string $token, Request $request, InvitationManager $invitations, Security $security): Response
    {
        // The token is a secret: keep it out of Referer headers sent to other sites
        $response = new Response(headers: ['Referrer-Policy' => 'no-referrer']);

        $user = $invitations->findInvitedUser($token);
        if ($user === null) {
            $response->setStatusCode(Response::HTTP_GONE);

            return $this->render('invitation/invalid.html.twig', response: $response);
        }

        $form = $this->createForm(SetPasswordType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var string $password */
            $password = $form->get('plainPassword')->getData();
            $invitations->accept($user, $password);
            $security->login($user, 'form_login', 'main');

            $this->addFlash('success', 'Ton mot de passe est enregistré. Bienvenue sur Cairn.');

            return $this->redirectToRoute('app_home', status: Response::HTTP_SEE_OTHER);
        }

        if ($form->isSubmitted()) {
            $response->setStatusCode(Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->render('invitation/accept.html.twig', [
            'form' => $form,
            'email' => $user->getUserIdentifier(),
        ], $response);
    }
}
