<?php

namespace App\Command;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[AsCommand(
    name: 'app:user:create',
    description: 'Crée un utilisateur avec mot de passe (réservé à l’initialisation, ex. premier administrateur)',
    help: <<<'HELP'
        La commande <info>%command.name%</info> crée un utilisateur capable de se connecter.

        Elle sert à initialiser Cairn, typiquement pour le premier administrateur :

          <info>php %command.full_name% --admin</info>

        Pour tous les autres comptes, utilise l'invitation depuis l'interface (Utilisateurs > Inviter) :
        la personne choisit elle-même son mot de passe et personne d'autre ne le connaît.

        Les informations manquantes ou invalides sont redemandées jusqu'à obtenir une saisie
        conforme ; le mot de passe n'est jamais affiché et doit être confirmé :

          <info>php %command.full_name%</info>
          <info>php %command.full_name% jane@example.com</info>

        En mode non interactif (<info>--no-interaction</info>), toute erreur arrête la commande.
        Évite de passer le mot de passe en argument : il finirait dans l'historique du shell.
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
        InputInterface $input,
        #[Argument('Adresse email utilisée pour se connecter')]
        ?string $email = null,
        #[Argument('Mot de passe en clair (demandé sans écho s\'il est omis)')]
        ?string $password = null,
        #[Option('Donne le rôle administrateur (gestion des comptes)')]
        bool $admin = false,
    ): int {
        if (!$input->isInteractive()) {
            $errors = [
                ...array_map(static fn (string $m): string => 'Email : '.$m, $this->emailErrors($email ?? '')),
                ...array_map(static fn (string $m): string => 'Mot de passe : '.$m, $this->passwordErrors($password ?? '')),
            ];

            if ($errors !== []) {
                $io->error($errors);

                return Command::FAILURE;
            }
        }

        $email = $this->resolveEmail($io, $email);
        $password = $this->resolvePassword($io, $password);

        $user = (new User())->setEmail($email)->setAdmin($admin);
        $user->setPassword($this->passwordHasher->hashPassword($user, $password));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $io->success(\sprintf($admin ? 'Administrateur « %s » créé.' : 'Utilisateur « %s » créé.', $email));

        return Command::SUCCESS;
    }

    /**
     * Keeps an email given as argument if valid, otherwise asks until a valid one is entered.
     */
    private function resolveEmail(SymfonyStyle $io, ?string $email): string
    {
        if ($email !== null) {
            $errors = $this->emailErrors($email);
            if ($errors === []) {
                return $email;
            }
            $io->error($errors);
        }

        $answer = $io->ask('Email', null, fn (?string $value): string => $this->assertValid(
            $value ?? '',
            $this->emailErrors($value ?? ''),
        ));

        return \is_string($answer) ? $answer : throw new \LogicException('The email question must return a string.');
    }

    /**
     * Keeps a password given as argument if valid, otherwise asks (hidden, with confirmation)
     * until a valid password is entered twice identically.
     */
    private function resolvePassword(SymfonyStyle $io, ?string $password): string
    {
        if ($password !== null) {
            $errors = $this->passwordErrors($password);
            if ($errors === []) {
                return $password;
            }
            $io->error($errors);
        }

        while (true) {
            $answer = $io->askHidden('Mot de passe', fn (?string $value): string => $this->assertValid(
                $value ?? '',
                $this->passwordErrors($value ?? ''),
            ));
            $confirmation = $io->askHidden('Confirme le mot de passe');

            if (\is_string($answer) && $answer === $confirmation) {
                return $answer;
            }

            $io->error('Les deux mots de passe ne correspondent pas. Recommence.');
        }
    }

    /**
     * Question validator: returns the value when valid, throws to make the question ask again.
     *
     * @param list<string> $errors
     */
    private function assertValid(string $value, array $errors): string
    {
        if ($errors !== []) {
            throw new InvalidArgumentException(implode("\n", $errors));
        }

        return $value;
    }

    /**
     * @return list<string>
     */
    private function emailErrors(string $email): array
    {
        return $this->messages($this->validator->validate((new User())->setEmail($email)));
    }

    /**
     * @return list<string>
     */
    private function passwordErrors(string $password): array
    {
        return $this->messages($this->validator->validate($password, [
            new Assert\NotBlank(),
            new Assert\Length(min: self::PASSWORD_MIN_LENGTH),
            new Assert\PasswordStrength(),
        ]));
    }

    /**
     * @return list<string>
     */
    private function messages(ConstraintViolationListInterface $violations): array
    {
        $messages = [];
        foreach ($violations as $violation) {
            $messages[] = (string) $violation->getMessage();
        }

        return $messages;
    }
}
