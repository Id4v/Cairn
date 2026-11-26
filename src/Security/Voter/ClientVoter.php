<?php

namespace App\Security\Voter;

use App\Entity\Client;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Every logged-in user creates, edits and archives clients (access_control requires ROLE_USER);
 * deleting a client for good, with its history, is reserved to admins.
 *
 * @extends Voter<string, Client>
 */
final class ClientVoter extends Voter
{
    public const string DELETE = 'CLIENT_DELETE';

    public function __construct(private readonly AccessDecisionManagerInterface $accessDecisionManager)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::DELETE && $subject instanceof Client;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return $token->getUser() instanceof User
            && $this->accessDecisionManager->decide($token, [User::ROLE_ADMIN]);
    }
}
