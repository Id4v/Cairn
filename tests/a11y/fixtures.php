<?php

/*
 * Accessibility audit fixtures (test environment): resets users and prints, as JSON, the
 * accounts and invitation token used by tests/a11y/run.mjs.
 */

use App\Entity\User;
use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';
(new Dotenv())->bootEnv(dirname(__DIR__, 2).'/.env');

$kernel = new Kernel('test', false);
$kernel->boot();
$em = $kernel->getContainer()->get('doctrine')->getManager();

// Native hash, accepted by the "auto" password hasher of security.yaml
$hash = static fn (string $plain): string => password_hash($plain, \PASSWORD_BCRYPT, ['cost' => 4]);

foreach ($em->getRepository(User::class)->findAll() as $user) {
    $em->remove($user);
}
$em->flush();

$password = 'Sentier-a11y-'.bin2hex(random_bytes(4));
$now = new DateTimeImmutable();

$admin = (new User())->setEmail('admin@a11y.test')->setAdmin(true);
$admin->setPassword($hash($password));

$member = (new User())->setEmail('membre@a11y.test');
$member->setPassword($hash($password));

$disabled = (new User())->setEmail('desactive@a11y.test')->setEnabled(false);
$disabled->setPassword($hash($password));

$token = bin2hex(random_bytes(32));
$invited = (new User())->setEmail('invite@a11y.test');
$invited->startInvitation(hash('sha256', $token), $now->modify('+72 hours'));

$expired = (new User())->setEmail('expire@a11y.test');
$expired->startInvitation(hash('sha256', bin2hex(random_bytes(32))), $now->modify('-1 hour'));

foreach ([$admin, $member, $disabled, $invited, $expired] as $user) {
    $em->persist($user);
}
$em->flush();

echo json_encode([
    'admin' => ['email' => $admin->getUserIdentifier(), 'password' => $password],
    'invitationToken' => $token,
], \JSON_THROW_ON_ERROR);
