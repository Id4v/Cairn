<?php

namespace App\Security\Voter;

use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Admins manage other accounts, never their own: an admin cannot lock themselves out
 * by removing their role, disabling or deleting their account.
 *
 * @extends Voter<string, User>
 */
final class UserVoter extends Voter
{
    public const string MANAGE = 'USER_MANAGE';

    public function __construct(private readonly AccessDecisionManagerInterface $accessDecisionManager)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::MANAGE && $subject instanceof User;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $currentUser = $token->getUser();

        return $currentUser instanceof User
            && $this->accessDecisionManager->decide($token, [User::ROLE_ADMIN])
            && $currentUser->getId() !== $subject->getId();
    }
}
