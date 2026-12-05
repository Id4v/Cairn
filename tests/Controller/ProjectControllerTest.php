<?php

namespace App\Tests\Controller;

use App\Entity\Project;
use App\Entity\ProjectActivityType;
use App\Entity\ProjectStatus;
use App\Entity\Tag;
use App\Entity\User;
use App\Tests\Support\ClientFixturesTrait;
use App\Tests\Support\ProjectFixturesTrait;
use App\Tests\Support\UserFixturesTrait;
use Doctrine\ORM\EntityManagerInterface;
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
        self::assertSelectorExists('[data-controller="show-more"][data-show-more-limit-value="8"] [data-show-more-target="item"][data-type="renamed"]', 'Long histories are folded after 8 events.');
    }

    public function testTagsAreChosenOrCreatedOnTheFlyOnTheProjectPage(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist(new Tag('Site vitrine'));
        $em->flush();
        $project = self::persistProject(self::persistClient('Acme'), 'Refonte');
        $this->browser->loginUser($this->member);
        $crawler = $this->browser->request('GET', '/projets/'.$project->getId().'/modifier');
        self::assertSelectorNotExists('#project_tags', 'Tags are edited on the project page, not in the edit form.');

        $crawler = $this->browser->request('GET', '/projets/'.$project->getId());
        self::assertSame(['Site vitrine'], $crawler->filter('#project_tags_tags option')->each(static fn (Crawler $option): string => $option->text()));
        self::assertSelectorExists('#project_tags_tags[multiple][data-controller="tag-field symfony--ux-autocomplete--autocomplete"]');
        self::assertSelectorNotExists('[data-test="project-tag"]');

        // As Tom Select submits them: an existing tag (other case), a new one with spaces, a duplicate
        $values = $crawler->selectButton('Enregistrer les tags')->form()->getPhpValues();
        $values['project_tags']['tags'] = ['site VITRINE', '  Appel   d’offres ', 'appel d’offres'];
        $this->browser->request('POST', '/projets/'.$project->getId().'/tags', $values);

        self::assertResponseRedirects('/projets/'.$project->getId().'#tags');
        $crawler = $this->browser->followRedirect();
        self::assertSelectorTextContains('[data-flash-type="success"]', 'Tags enregistrés.');
        self::assertSame(['Appel d’offres', 'Site vitrine'], $crawler->filter('[data-test="project-tag"]')->each(static fn (Crawler $tag): string => $tag->text()));
        self::assertSame(['Appel d’offres', 'Site vitrine'], $crawler->filter('#project_tags_tags option[selected]')->each(static fn (Crawler $option): string => $option->text()));
        self::assertCount(2, $em->getRepository(Tag::class)->findAll(), 'The existing tag is reused, the new one created once.');
        self::assertSelectorTextContains('[data-type="tag_added"]', 'Appel d’offres');

        $values['project_tags']['tags'] = ['Site vitrine'];
        $this->browser->request('POST', '/projets/'.$project->getId().'/tags', $values);
        $this->browser->followRedirect();
        self::assertSelectorTextContains('[data-type="tag_removed"]', 'Appel d’offres');
        self::assertCount(2, $em->getRepository(Tag::class)->findAll(), 'An unused tag stays available.');
    }

    public function testTooLongTagIsRefused(): void
    {
        $project = self::persistProject(self::persistClient('Acme'), 'Refonte');
        $this->browser->loginUser($this->member);
        $crawler = $this->browser->request('GET', '/projets/'.$project->getId());

        $values = $crawler->selectButton('Enregistrer les tags')->form()->getPhpValues();
        $values['project_tags']['tags'] = [str_repeat('a', 51)];
        $this->browser->request('POST', '/projets/'.$project->getId().'/tags', $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextSame('h1', 'Refonte');
        self::assertSelectorTextContains('#project_tags_tags_errors', 'est trop long : 50 caractères au plus.');
        self::assertCount(0, self::reloadProject($project)?->getTags() ?? []);
    }

    public function testFilterAndSearchByTag(): void
    {
        $client = self::persistClient('Acme');
        $web = new Tag('Site web');
        $audit = new Tag('Audit');
        self::persistProject($client, 'Refonte')->addTag($web)->addTag($audit);
        self::persistProject($client, 'Boutique')->addTag($web);
        self::persistProject($client, 'Conseil');
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->browser->loginUser($this->member);

        $crawler = $this->browser->request('GET', '/projets');
        self::assertSame(['Audit', 'Site web'], $crawler->filter('#filter-tag option[value!=""]')->each(static fn (Crawler $option): string => $option->text()));
        self::assertSame(['Audit', 'Site web'], $crawler->filter('[data-test="project-row"][data-name="Refonte"] [data-test="project-tag"]')->each(static fn (Crawler $tag): string => $tag->text()));

        $crawler = $this->browser->click($crawler->filter('[data-test="project-row"][data-name="Boutique"] [data-test="project-tag"]')->link());
        self::assertSame(['Boutique', 'Refonte'], $this->names($crawler), 'A tag links to its projects.');
        self::assertSame((string) $web->getId(), $crawler->filter('#filter-tag option[selected]')->attr('value'));
        self::assertCount(3, $crawler->filter('[data-test="project-tag"]'), 'The other tags of a filtered project stay shown.');

        $crawler = $this->browser->request('GET', '/projets?q=audi');
        self::assertSame(['Refonte'], $this->names($crawler), 'The search also looks at tag names.');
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

        // Since Symfony 8.2, an invalid CSRF token is a 403, not an authentication failure
        self::assertResponseStatusCodeSame(403);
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
