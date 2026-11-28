<?php

/*
 * Accessibility audit fixtures (test environment): resets users and clients and prints, as JSON,
 * the accounts, invitation token and client used by tests/a11y/run.mjs.
 */

use App\Entity\Client;
use App\Entity\ClientStatus;
use App\Entity\Contact;
use App\Entity\ContactPhone;
use App\Entity\ContactStatus;
use App\Entity\PhoneType;
use App\Entity\Project;
use App\Entity\ProjectNote;
use App\Entity\ProjectStatus;
use App\Entity\Tag;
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

// Projects, then clients (a client with projects cannot be deleted): their history goes with them
foreach ($em->getRepository(Project::class)->findAll() as $project) {
    $em->remove($project);
}
$em->flush();
foreach ($em->getRepository(Tag::class)->findAll() as $tag) {
    $em->remove($tag);
}
foreach ($em->getRepository(Client::class)->findAll() as $client) {
    $em->remove($client);
}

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

$client = (new Client())->setName('Pierres & Fils')->setStatus(ClientStatus::Client)
    ->setEmail('contact@pierres.test')->setPhone('04 12 34 56 78')->setWebsite('https://pierres.test')
    ->setNotes("Rencontré au salon de printemps.\nRappeler en septembre.");
$client->getAddress()->setLine1('3 chemin du Cairn')->setPostalCode('38000')->setCity('Grenoble');
$prospect = (new Client())->setName('Balise Conseil');
$archived = (new Client())->setName('Ancien Sentier')->archive($now);
foreach ([$client, $prospect, $archived] as $entity) {
    $em->persist($entity);
}
$em->flush();
$jeanne = (new Contact($client))->setFirstName('Jeanne')->setLastName('Martin')->setJobTitle('Directrice des achats')
    ->setEmail('jeanne.martin@pierres.test')
    ->addPhone((new ContactPhone())->setNumber('06 12 34 56 78'))
    ->addPhone((new ContactPhone())->setType(PhoneType::Direct)->setNumber('04 12 34 56 70'));
$paul = (new Contact($client))->setFirstName('Paul')->setLastName('Bernard')->setStatus(ContactStatus::Left);
$em->persist($jeanne);
$em->persist($paul);
$client->setPrimaryContact($jeanne);
// A few changes so the history shows each kind of event
$client->setName('Pierres et Fils')->setStatus(ClientStatus::Prospect);
$em->flush();
$client->setStatus(ClientStatus::Client)->setPhone('04 12 34 56 79');
$em->flush();

// Projects: one with contacts and notes, one archived and empty
$project = (new Project($client))->setName('Refonte du site')->setStatus(ProjectStatus::InProgress)
    ->setDescription("Nouveau site vitrine.\nMise en ligne prévue au printemps.");
$archivedProject = (new Project($prospect))->setName('Audit 2025')->setStatus(ProjectStatus::Done)->archive($now);
$em->persist($project);
$em->persist($archivedProject);
$em->flush();
$project->addContact($jeanne)->addContact($paul)->setPrimaryContact($jeanne);
$siteTag = new Tag('Site vitrine');
$project->addTag($siteTag)->addTag(new Tag('Appel d’offres'));
$em->persist(new Tag('Maintenance'));
$project->setStatus(ProjectStatus::OnHold);
$note = (new ProjectNote($project))->setContent('<p>Appel avec <strong>Jeanne</strong>.</p><ul><li><p>Devis à envoyer avant vendredi</p></li><li><p>Voir le <a href="https://pierres.test" rel="noopener noreferrer" target="_blank">site actuel</a></p></li></ul><blockquote><p>On veut quelque chose de simple.</p></blockquote>');
$em->persist($note);
$em->persist((new ProjectNote($project))->setContent('<p>Maquettes validées.</p>'));
$em->flush();

echo json_encode([
    'admin' => ['email' => $admin->getUserIdentifier(), 'password' => $password],
    'invitationToken' => $token,
    'clientId' => $client->getId(),
    'archivedClientId' => $archived->getId(),
    'contactId' => $jeanne->getId(),
    'projectId' => $project->getId(),
    'archivedProjectId' => $archivedProject->getId(),
    'noteId' => $note->getId(),
    'tagId' => $siteTag->getId(),
], \JSON_THROW_ON_ERROR);
