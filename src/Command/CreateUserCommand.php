<?php

namespace App\Command;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Ask;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[AsCommand(
    name: 'app:user:create',
    description: 'Create a user who can log in to the application',
    help: <<<'HELP'
        The <info>%command.name%</info> command creates a user able to log in.

        Missing arguments are asked interactively; the password is never echoed:

          <info>php %command.full_name%</info>
          <info>php %command.full_name% jane@example.com</info>

        Avoid passing the password as an argument: it would end up in your shell history.
        HELP,
)]
final readonly class CreateUserCommand
{
    public const int PASSWORD_MIN_LENGTH = 8;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $passwordHasher,
        private ValidatorInterface $validator,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Email address used to log in')]
        #[Ask('Email')]
        string $email,
        #[Argument('Plain password (asked without echo when omitted)')]
        #[Ask('Password', hidden: true)]
        string $password,
    ): int {
        $user = (new User())->setEmail($email);

        $violations = $this->validator->validate($user);
        $violations->addAll($this->validator->validate($password, [
            new Assert\NotBlank(),
            new Assert\Length(min: self::PASSWORD_MIN_LENGTH),
        ]));

        if (\count($violations) > 0) {
            $io->error($this->formatViolations($violations));

            return Command::FAILURE;
        }

        $user->setPassword($this->passwordHasher->hashPassword($user, $password));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $io->success(\sprintf('User "%s" created.', $email));

        return Command::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function formatViolations(ConstraintViolationListInterface $violations): array
    {
        $messages = [];
        foreach ($violations as $violation) {
            $field = $violation->getPropertyPath() ?: 'password';
            $messages[] = \sprintf('%s: %s', $field, $violation->getMessage());
        }

        return $messages;
    }
}
