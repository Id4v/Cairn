<?php

namespace App\Security\Voter;

use App\Entity\Project;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Every logged-in user creates, edits and archives projects (access_control requires ROLE_USER);
 * deleting a project for good, with its notes and history, is reserved to admins.
 *
 * @extends Voter<string, Project>
 */
final class ProjectVoter extends Voter
{
    public const string DELETE = 'PROJECT_DELETE';

    public function __construct(private readonly AccessDecisionManagerInterface $accessDecisionManager)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::DELETE && $subject instanceof Project;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return $token->getUser() instanceof User
            && $this->accessDecisionManager->decide($token, [User::ROLE_ADMIN]);
    }
}
