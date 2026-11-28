<?php

namespace App\Tests\Controller;

use App\Entity\Project;
use App\Entity\ProjectActivityType;
use App\Entity\ProjectNote;
use App\Entity\User;
use App\Tests\Support\ClientFixturesTrait;
use App\Tests\Support\ProjectFixturesTrait;
use App\Tests\Support\UserFixturesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;

final class ProjectNoteControllerTest extends WebTestCase
{
    use ClientFixturesTrait;
    use ProjectFixturesTrait;
    use UserFixturesTrait;

    private KernelBrowser $browser;
    private User $member;
    private Project $project;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        self::removeAllClients();
        self::removeAllUsers();
        $this->member = self::createActiveUser('member@example.com');
        $this->project = self::persistProject(self::persistClient('Acme'), 'Refonte');
    }

    protected function tearDown(): void
    {
        Clock::set(new NativeClock());
        parent::tearDown();
    }

    public function testAddNotesShownMostRecentFirst(): void
    {
        $this->browser->loginUser($this->member);
        $this->browser->request('GET', $this->projectUrl());
        self::assertSelectorExists('[data-test="project-notes-empty"]');
        self::assertSelectorExists('[data-controller="note-composer"][data-note-composer-open-value="false"] button[data-test="project-note-composer"][hidden]', 'The composer card is shown by JavaScript, the form stays usable without it.');

        $this->browser->submitForm('Ajouter la note', ['project_note[content]' => "Appel avec Jeanne.\nDevis à envoyer."]);
        self::assertResponseRedirects($this->projectUrl().'#notes');
        $this->browser->followRedirect();
        $this->browser->submitForm('Ajouter la note', ['project_note[content]' => 'Devis envoyé.']);
        $crawler = $this->browser->followRedirect();

        self::assertSelectorTextContains('[data-flash-type="success"]', 'Note ajoutée.');
        self::assertSame(['Devis envoyé.', "Appel avec Jeanne.\nDevis à envoyer."], $crawler->filter('[data-test="project-note-content"]')->each(static fn ($node): string => $node->text(normalizeWhitespace: false)));
        self::assertSelectorTextContains('[data-test="project-note"]', 'member@example.com');
        self::assertSelectorNotExists('[data-test="project-note-edited"]');
        self::assertSelectorTextSame('[data-test="project-notes-day"]', 'Aujourd’hui', 'Notes are grouped by day.');
        self::assertSelectorTextSame('[data-test="project-note-initials"]', 'ME', 'Initials of member@example.com.');
        self::assertSame(
            ['Modifier la note « Devis envoyé. »', 'Modifier la note « Appel avec Jeanne. »'],
            $crawler->filter('a[aria-label^="Modifier la note"]')->each(static fn ($link): string => (string) $link->attr('aria-label')),
            'Notes of the same minute keep distinct action labels.',
        );
        self::assertSelectorExists('[data-type="note_added"]');
        self::assertSelectorTextNotContains('[data-test="project-activity"]', 'Devis', 'The content is not copied into the history.');
    }

    public function testRichTextIsKeptAndSanitized(): void
    {
        $this->browser->loginUser($this->member);
        $this->browser->request('GET', $this->projectUrl());
        self::assertSelectorExists('[data-controller="rich-text"] [role="toolbar"][hidden] button[aria-label="Gras"]', 'Toolbar shown by JavaScript only.');
        self::assertSelectorExists('[data-controller="rich-text"] textarea#project_note_content[data-rich-text-target="input"]', 'The textarea stays the submitted field.');

        $this->browser->submitForm('Ajouter la note', ['project_note[content]' => '<p onclick="alert(1)">Appel <strong>important</strong> avec <a href="javascript:alert(1)">Jeanne</a></p>'
            .'<ul><li><p>Devis</p></li></ul><blockquote><p>Citation</p></blockquote><p><a href="https://acme.test">site</a></p>'
            .'<script>alert(1)</script><img src="x" onerror="alert(1)"><h1>Titre</h1>']);
        $this->browser->followRedirect();

        $html = (string) $this->notes()[0]->getContent();
        self::assertStringContainsString('<strong>important</strong>', $html);
        self::assertStringContainsString('<ul><li><p>Devis</p></li></ul>', $html);
        self::assertStringContainsString('<blockquote><p>Citation</p></blockquote>', $html);
        self::assertStringContainsString('<a href="https://acme.test" rel="noopener noreferrer" target="_blank">site</a>', $html);
        self::assertStringContainsString('Titre', $html, 'A heading keeps its text.');
        foreach (['onclick', 'javascript:', '<script', 'alert', '<img', '<h1'] as $removed) {
            self::assertStringNotContainsString($removed, $html);
        }
        self::assertSelectorExists('[data-test="project-note-content"] strong');
        self::assertSelectorExists('a[aria-label="Modifier la note « Appel important avec Jeanne »"]', 'The excerpt is the text, without tags.');
    }

    public function testPlainTextSentWithoutJavaScriptBecomesParagraphs(): void
    {
        $this->browser->loginUser($this->member);
        $this->browser->request('GET', $this->projectUrl());

        $this->browser->submitForm('Ajouter la note', ['project_note[content]' => "Appel avec <Jeanne> & Paul.\nDevis demain.\n\nSuite au prochain appel."]);

        self::assertSame('<p>Appel avec &lt;Jeanne&gt; &amp; Paul.<br />'."\n".'Devis demain.</p><p>Suite au prochain appel.</p>', $this->notes()[0]->getContent());
    }

    public function testAnEmptyEditorIsABlankNote(): void
    {
        $this->browser->loginUser($this->member);
        $this->browser->request('GET', $this->projectUrl());

        $this->browser->submitForm('Ajouter la note', ['project_note[content]' => '<p></p><p><strong> </strong></p>']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#project_note_content_errors', 'Écris le contenu de la note.');
    }

    public function testBlankNoteShowsTheErrorOnTheProjectPage(): void
    {
        $this->browser->loginUser($this->member);
        $this->browser->request('GET', $this->projectUrl());

        $this->browser->submitForm('Ajouter la note', ['project_note[content]' => '   ']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('[data-note-composer-open-value="true"]', 'The composer stays open on the error.');
        self::assertSelectorTextSame('h1', 'Refonte');
        self::assertSelectorTextContains('#project_note_content_errors', 'Écris le contenu de la note.');
        self::assertCount(0, $this->notes());
    }

    public function testAnyoneEditsANoteAndTheEditIsSigned(): void
    {
        $author = self::createActiveUser('author@example.com');
        $this->browser->loginUser($author);
        $this->browser->request('GET', $this->projectUrl());
        $this->browser->submitForm('Ajouter la note', ['project_note[content]' => 'Premier jet.']);
        $note = $this->notes()[0];

        $this->browser->loginUser($this->member);
        $crawler = $this->browser->request('GET', $this->projectUrl());
        $this->browser->click($crawler->filter('a[aria-label^="Modifier la note «"]')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Écrite le');
        self::assertSelectorTextContains('main', 'par author@example.com');

        // A minute later, so the edit is visible
        Clock::set(new MockClock((new \DateTimeImmutable())->modify('+1 minute')));
        $this->browser->submitForm('Enregistrer', ['project_note[content]' => 'Version relue.']);

        self::assertResponseRedirects($this->projectUrl().'#notes');
        $this->browser->followRedirect();
        self::assertSelectorTextContains('[data-flash-type="success"]', 'Note enregistrée.');
        self::assertSelectorTextSame('[data-test="project-note-content"]', 'Version relue.');
        self::assertSelectorTextContains('[data-test="project-note-edited"]', 'par member@example.com');
        self::assertSelectorTextContains('[data-test="project-note"]', 'author@example.com', 'The author stays.');
        self::assertSelectorExists('[data-type="note_updated"]');

        $reloaded = $this->notes()[0];
        self::assertSame($note->getId(), $reloaded->getId());
        self::assertSame('author@example.com', $reloaded->getCreatedBy()?->getEmail());
        self::assertSame('member@example.com', $reloaded->getUpdatedBy()?->getEmail());
    }

    public function testANoteIsEditedInPlaceThroughItsTurboFrame(): void
    {
        $this->browser->loginUser($this->member);
        $this->browser->request('GET', $this->projectUrl());
        $this->browser->submitForm('Ajouter la note', ['project_note[content]' => 'Premier jet.']);
        $note = $this->notes()[0];
        $frame = 'note-'.$note->getId();
        $crawler = $this->browser->request('GET', $this->projectUrl());
        self::assertSelectorExists('turbo-frame#'.$frame.' a[aria-label^="Modifier la note"]', 'The pencil is inside the frame of the note.');

        // As Turbo loads it into the frame
        $crawler = $this->browser->request('GET', $crawler->filter('turbo-frame#'.$frame.' a[aria-label^="Modifier la note"]')->attr('href') ?? '', server: ['HTTP_TURBO_FRAME' => $frame]);
        self::assertSelectorExists('turbo-frame#'.$frame.' form [data-controller="rich-text"]');
        self::assertSelectorTextSame('turbo-frame#'.$frame.' label', 'Modifier la note');
        self::assertSelectorExists('turbo-frame#'.$frame.' form[action="/projets/'.$this->project->getId().'/notes/'.$note->getId().'/modifier"]', 'Posts to the note, not to the page holding the frame.');

        $form = $crawler->filter('turbo-frame#'.$frame)->selectButton('Enregistrer')->form(['project_note[content]' => '<p>Version relue.</p>']);
        $this->browser->submit($form, serverParameters: ['HTTP_TURBO_FRAME' => $frame]);
        self::assertResponseRedirects($this->projectUrl().'#notes');

        $this->browser->followRedirect();
        self::assertSelectorTextSame('turbo-frame#'.$frame.' [data-test="project-note-content"]', 'Version relue.', 'The project page holds the updated frame.');
        self::assertSelectorNotExists('[data-flash-type="success"]', 'No flash consumed by a frame request.');
    }

    public function testDeleteANoteAfterConfirmation(): void
    {
        $this->browser->loginUser($this->member);
        $this->browser->request('GET', $this->projectUrl());
        $this->browser->submitForm('Ajouter la note', ['project_note[content]' => 'À supprimer.']);
        $this->browser->followRedirect();
        $note = $this->notes()[0];
        self::assertSelectorExists('dialog#delete-note-'.$note->getId().'[aria-describedby="delete-note-'.$note->getId().'-description"]');

        $this->browser->submitForm('Supprimer la note');

        self::assertResponseRedirects($this->projectUrl().'#notes');
        $this->browser->followRedirect();
        self::assertSelectorTextContains('[data-flash-type="success"]', 'Note supprimée.');
        self::assertSelectorExists('[data-test="project-notes-empty"]');
        self::assertSame([], $this->notes());
        self::assertSame(
            [ProjectActivityType::Created, ProjectActivityType::NoteAdded, ProjectActivityType::NoteRemoved],
            array_map(static fn ($activity) => $activity->getType(), self::projectActivitiesOf($this->project)),
        );
    }

    public function testANoteIsOnlyReachedThroughItsProject(): void
    {
        $this->browser->loginUser($this->member);
        $this->browser->request('GET', $this->projectUrl());
        $this->browser->submitForm('Ajouter la note', ['project_note[content]' => 'Note.']);
        $note = $this->notes()[0];
        $other = self::persistProject(self::persistClient('Autre'), 'Autre projet');

        $this->browser->request('GET', '/projets/'.$other->getId().'/notes/'.$note->getId().'/modifier');

        self::assertResponseStatusCodeSame(404);
    }

    public function testDeletingAProjectDeletesItsNotes(): void
    {
        $this->browser->loginUser($this->member);
        $this->browser->request('GET', $this->projectUrl());
        $this->browser->submitForm('Ajouter la note', ['project_note[content]' => 'Note.']);
        $this->browser->loginUser(self::createActiveUser('admin@example.com', admin: true));
        $this->browser->request('GET', $this->projectUrl());

        $this->browser->submitForm('Supprimer définitivement');

        self::assertResponseRedirects('/projets');
        self::assertSame([], self::getContainer()->get(EntityManagerInterface::class)->getRepository(ProjectNote::class)->findAll());
    }

    private function projectUrl(): string
    {
        return '/projets/'.$this->project->getId();
    }

    /**
     * @return list<ProjectNote> most recent first
     */
    private function notes(): array
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->getRepository(ProjectNote::class)->findBy(['project' => $this->project->getId()], ['createdAt' => 'DESC', 'id' => 'DESC']);
    }
}
