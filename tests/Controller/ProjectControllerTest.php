<?php

namespace App\Tests\Controller;

use App\Entity\Project;
use App\Entity\ProjectActivityType;
use App\Entity\ProjectStatus;
use App\Entity\User;
use App\Tests\Support\ClientFixturesTrait;
use App\Tests\Support\ProjectFixturesTrait;
use App\Tests\Support\UserFixturesTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

final class ProjectControllerTest extends WebTestCase
{
    use ClientFixturesTrait;
    use ProjectFixturesTrait;
    use UserFixturesTrait;

    private KernelBrowser $browser;
    private User $member;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        self::removeAllClients();
        self::removeAllUsers();
        $this->member = self::createActiveUser('member@example.com');
    }

    public function testAnonymousVisitorIsSentToLogin(): void
    {
        $this->browser->request('GET', '/projets');

        self::assertResponseRedirects('/login');
    }

    public function testEmptyListInvitesToAddTheFirstProject(): void
    {
        $this->browser->loginUser($this->member);

        $this->browser->request('GET', '/projets');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('nav a[aria-current="page"]', 'Projets');
        self::assertSelectorExists('[data-test="project-empty-state"] button[commandfor="new-project-dialog"]');
        self::assertSelectorNotExists('[data-test="project-filters"]');
    }

    public function testListHidesArchivedProjectsAndFilters(): void
    {
        $acme = self::persistClient('Acme');
        $zebre = self::persistClient('Zèbre Conseil');
        self::persistClient('Sans projet');
        self::persistProject($acme, 'refonte', ProjectStatus::InProgress);
        self::persistProject($zebre, 'Audit', ProjectStatus::Discussion);
        self::persistProject($acme, 'Ancien', ProjectStatus::Done, archived: true);
        $this->browser->loginUser($this->member);

        $crawler = $this->browser->request('GET', '/projets');
        self::assertSame(['Audit', 'refonte'], $this->names($crawler), 'Sorted by name, case-insensitive, without archived projects.');
        self::assertSelectorTextContains('[data-test="project-count"]', '2 projets');
        self::assertSame(['Acme', 'Zèbre Conseil'], $crawler->filter('#filter-client option[value!=""]')->each(static fn (Crawler $option): string => $option->text()), 'Only clients with projects.');

        $crawler = $this->browser->request('GET', '/projets?archived=1');
        self::assertSame(['Ancien', 'Audit', 'refonte'], $this->names($crawler));

        $crawler = $this->browser->request('GET', '/projets?client='.$acme->getId().'&archived=1');
        self::assertSame(['Ancien', 'refonte'], $this->names($crawler));
        self::assertSame((string) $acme->getId(), $crawler->filter('#filter-client option[selected]')->attr('value'));

        $crawler = $this->browser->request('GET', '/projets?status=in_progress');
        self::assertSame(['refonte'], $this->names($crawler));

        $crawler = $this->browser->request('GET', '/projets?q=REF');
        self::assertSame(['refonte'], $this->names($crawler));

        $crawler = $this->browser->request('GET', '/projets?q=%25');
        self::assertSame([], $this->names($crawler), 'LIKE wildcards are searched literally.');
        self::assertSelectorExists('[data-test="project-no-match"]');

        $crawler = $this->browser->request('GET', '/projets?status=inconnu');
        self::assertResponseIsSuccessful();
        self::assertSame(['Audit', 'refonte'], $this->names($crawler), 'An unknown status is ignored.');
    }

    public function testCreateProjectFromTheDialog(): void
    {
        $client = self::persistClient('Acme');
        $this->browser->loginUser($this->member);
        $this->browser->request('GET', '/projets');

        $this->browser->submitForm('Créer le projet', [
            'new_project[name]' => 'Refonte du site',
            'new_project[client]' => (string) $client->getId(),
            'new_project[status]' => 'discussion',
        ]);

        $project = $this->findProject('Refonte du site');
        self::assertResponseRedirects('/projets/'.$project->getId());
        self::assertSame($client->getId(), $project->getClient()->getId());

        $this->browser->followRedirect();
        self::assertSelectorTextContains('[data-flash-type="success"]', 'Projet « Refonte du site » créé.');
        self::assertSelectorTextSame('h1', 'Refonte du site');
        self::assertSelectorTextContains('[data-test="project-status"]', 'En discussion');
        self::assertSelectorExists('[data-test="project-description-empty"]');
        self::assertSelectorTextContains('[data-test="project-activity-item"][data-type="created"]', 'par member@example.com');
    }

    public function testCreationErrorsReopenTheDialog(): void
    {
        $this->browser->loginUser($this->member);
        $this->browser->request('GET', '/projets/nouveau');
        self::assertSelectorExists('dialog#new-project-dialog[data-dialog-open-value="true"]', 'A direct link opens the dialog.');

        $this->browser->submitForm('Créer le projet', ['new_project[name]' => '  ']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('dialog#new-project-dialog[data-dialog-open-value="true"]');
        self::assertSelectorTextContains('#new_project_name_errors', 'Indique le nom du projet.');
        self::assertSelectorTextContains('#new_project_client_errors', 'Choisis le client du projet.');
    }

    public function testCreationErrorFromAClientPageKeepsTheClient(): void
    {
        $client = self::persistClient('Acme');
        $this->browser->loginUser($this->member);
        $this->browser->request('GET', '/clients/'.$client->getId());

        $this->browser->submitForm('Créer le projet', ['new_project[name]' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#new-project-dialog', 'Projet pour Acme.');
        self::assertSelectorNotExists('#new_project_client');
        $this->browser->submitForm('Créer le projet', ['new_project[name]' => 'Refonte']);
        self::assertSame($client->getId(), $this->findProject('Refonte')->getClient()->getId());
    }

    public function testEditAndSeeChangesInTheHistory(): void
    {
        $project = self::persistProject(self::persistClient('Acme'), 'Refonte');
        $this->browser->loginUser($this->member);
        $this->browser->request('GET', '/projets/'.$project->getId().'/modifier');
        self::assertResponseIsSuccessful();

        $this->browser->submitForm('Enregistrer', [
            'project[name]' => 'Refonte du site',
            'project[status]' => 'on_hold',
            'project[description]' => "Site vitrine.\nEn attente du contenu.",
        ]);

        self::assertResponseRedirects('/projets/'.$project->getId());
        $this->browser->followRedirect();
        self::assertSelectorTextContains('[data-flash-type="success"]', 'Projet enregistré.');
        self::assertSelectorTextContains('[data-test="project-description"]', 'En attente du contenu.');
        self::assertSelectorTextContains('[data-test="project-status"]', 'En attente');
        self::assertSelectorTextContains('[data-type="renamed"]', '« Refonte » devient « Refonte du site »');
        self::assertSelectorTextContains('[data-type="status_changed"]', 'En discussion → En attente');
        self::assertSelectorExists('[data-type="description_updated"]');
    }

    public function testEditRejectsABlankName(): void
    {
        $project = self::persistProject(self::persistClient('Acme'), 'Refonte');
        $this->browser->loginUser($this->member);
        $this->browser->request('GET', '/projets/'.$project->getId().'/modifier');

        $this->browser->submitForm('Enregistrer', ['project[name]' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#project_name_errors', 'Indique le nom du projet.');
        self::assertCount(1, self::projectActivitiesOf($project), 'Nothing saved.');
    }

    public function testArchiveAndRestore(): void
    {
        $project = self::persistProject(self::persistClient('Acme'), 'Refonte', ProjectStatus::InProgress);
        $this->browser->loginUser($this->member);
        $this->browser->request('GET', '/projets/'.$project->getId());

        $this->browser->submitForm('Archiver');
        self::assertResponseRedirects('/projets/'.$project->getId());
        $this->browser->followRedirect();
        self::assertSelectorExists('[data-test="project-archived"]');
        self::assertSelectorTextContains('[data-test="project-status"]', 'En cours', 'Archiving keeps the status.');
        $this->browser->request('GET', '/projets');
        self::assertSelectorNotExists('[data-test="project-row"]');

        $this->browser->request('GET', '/projets/'.$project->getId());
        $this->browser->submitForm('Désarchiver');
        $this->browser->followRedirect();
        self::assertSelectorNotExists('[data-test="project-archived"]');

        self::assertSame(
            [ProjectActivityType::Created, ProjectActivityType::Archived, ProjectActivityType::Restored],
            array_map(static fn ($activity) => $activity->getType(), self::projectActivitiesOf($project)),
        );
    }

    public function testArchiveRequiresAValidCsrfToken(): void
    {
        $project = self::persistProject(self::persistClient('Acme'), 'Refonte');
        $this->browser->loginUser($this->member);

        $this->browser->request('POST', '/projets/'.$project->getId().'/archiver', ['_token' => 'invalid']);

        self::assertResponseRedirects('http://localhost/login');
        self::assertFalse(self::reloadProject($project)?->isArchived());
    }

    public function testOnlyAdminsDeleteProjects(): void
    {
        $client = self::persistClient('Acme');
        $project = self::persistProject($client, 'Refonte');
        $this->browser->loginUser($this->member);

        $this->browser->request('GET', '/projets/'.$project->getId());
        self::assertSelectorNotExists('#delete-project-dialog');
        // Access is checked before the CSRF token
        $this->browser->request('POST', '/projets/'.$project->getId().'/supprimer', ['_token' => 'any']);
        self::assertResponseStatusCodeSame(403);
        self::assertNotNull(self::reloadProject($project));

        $this->browser->loginUser(self::createActiveUser('admin@example.com', admin: true));
        $this->browser->request('GET', '/projets/'.$project->getId());
        self::assertSelectorExists('dialog#delete-project-dialog[aria-describedby="delete-project-description"]');
        $this->browser->submitForm('Supprimer définitivement');

        self::assertResponseRedirects('/projets');
        $this->browser->followRedirect();
        self::assertSelectorTextContains('[data-flash-type="success"]', 'Projet « Refonte » supprimé');
        self::assertNull(self::reloadProject($project));

        $this->browser->request('GET', '/clients/'.$client->getId());
        self::assertSelectorTextContains('[data-type="project_removed"]', 'Refonte');
        self::assertSelectorExists('[data-test="client-projects-empty"]');
    }

    public function testUnknownProjectIsNotFound(): void
    {
        $this->browser->loginUser($this->member);

        $this->browser->request('GET', '/projets/999999');

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @return list<string>
     */
    private function names(Crawler $crawler): array
    {
        return $crawler->filter('[data-test="project-row"]')->each(static fn (Crawler $row): string => (string) $row->attr('data-name'));
    }

    private function findProject(string $name): Project
    {
        $em = static::getContainer()->get('doctrine')->getManager();
        $em->clear();

        return $em->getRepository(Project::class)->findOneBy(['name' => $name])
            ?? throw new \RuntimeException(\sprintf('No project named "%s".', $name));
    }
}
