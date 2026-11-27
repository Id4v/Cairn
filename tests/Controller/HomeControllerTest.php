<?php

namespace App\Tests\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HomeControllerTest extends WebTestCase
{
    private const string EMAIL = 'jane@example.com';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        $em = static::getContainer()->get(EntityManagerInterface::class);
        foreach ($em->getRepository(User::class)->findAll() as $user) {
            $em->remove($user);
        }
        $em->flush();

        $user = (new User())->setEmail(self::EMAIL);
        $user->setPassword('not-used-by-login-user');
        $em->persist($user);
        $em->flush();

        $this->client->loginUser($user);
    }

    public function testHomeRendersInAppLayout(): void
    {
        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertPageTitleSame('Accueil · Cairn');
        self::assertSelectorTextSame('main h1', 'Accueil');
        self::assertSelectorExists('a[href="#contenu"]');
        self::assertSelectorExists('main#contenu');
    }

    public function testSidebarShowsActiveNavigationAndCurrentUser(): void
    {
        $this->client->request('GET', '/');

        self::assertSelectorTextSame('nav[aria-label="Navigation principale"] a[aria-current="page"]', 'Accueil');
        self::assertSelectorTextSame('[data-test="current-user"]', self::EMAIL);
        self::assertSelectorExists('aside#sidebar a[href="/logout"]');
    }

    public function testSidebarOffersThemeSwitcher(): void
    {
        $crawler = $this->client->request('GET', '/');

        $options = $crawler->filter('aside#sidebar [data-controller="theme"] button[data-theme-target="option"]');
        self::assertSame(
            ['system', 'light', 'dark'],
            $options->each(static fn ($button): ?string => $button->attr('data-theme-theme-param')),
        );
        self::assertSame(['Thème du système', 'Thème clair', 'Thème sombre'], $options->each(static fn ($button): ?string => $button->attr('aria-label')));
        self::assertCount(3, $options->filter('svg'));
        self::assertStringContainsString("localStorage.getItem('cairn-theme')", $crawler->filter('head script')->text());
    }

    public function testSidebarCanBeCollapsedAccessibly(): void
    {
        $crawler = $this->client->request('GET', '/');

        $toggle = $crawler->filter('aside#sidebar button[data-sidebar-target="toggle"]');
        self::assertSame('sidebar', $toggle->attr('aria-controls'));
        self::assertStringContainsString('Replier le menu', $toggle->text());
        self::assertStringContainsString('Déplier le menu', $toggle->text());

        // Labels stay in the DOM when collapsed (screen-reader only), so every link keeps a name
        $links = $crawler->filter('nav[aria-label="Navigation principale"] a');
        self::assertSame(['Accueil', 'Clients', 'Projets'], $links->each(static fn ($link): string => trim($link->text())));
        self::assertCount(3, $links->filter('svg'));
        self::assertStringContainsString("localStorage.getItem('cairn-sidebar')", $crawler->filter('head script')->text());
    }

    public function testLogoutLinkEndsTheSession(): void
    {
        $crawler = $this->client->request('GET', '/');
        $this->client->click($crawler->selectLink('Se déconnecter')->link());

        self::assertResponseRedirects('/login');
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/login');
    }
}
