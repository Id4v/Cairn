<?php

namespace App\Tests\Templates;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Twig\Environment;

final class FlashMessagesTest extends KernelTestCase
{
    /**
     * @param array<string, list<string>> $flashes
     */
    private function render(array $flashes): Crawler
    {
        self::bootKernel();

        $session = new Session(new MockArraySessionStorage());
        foreach ($flashes as $type => $messages) {
            foreach ($messages as $message) {
                $session->getFlashBag()->add($type, $message);
            }
        }
        $request = new Request();
        $request->setSession($session);
        self::getContainer()->get(RequestStack::class)->push($request);

        $html = self::getContainer()->get(Environment::class)->render('layouts/_flash_messages.html.twig');

        return new Crawler($html);
    }

    public function testRendersNothingWithoutFlashes(): void
    {
        self::assertCount(0, $this->render([])->filter('[data-test="flash-messages"]'));
    }

    public function testRendersEachMessageWithItsStyleAndRole(): void
    {
        $crawler = $this->render([
            'success' => ['Utilisateur créé.'],
            'danger' => ['Impossible de supprimer cette balise.'],
            'warning' => ['Cette balise expire demain.'],
        ]);

        $success = $crawler->filter('[data-flash-type="success"]');
        self::assertSame('Utilisateur créé.', trim($success->text()));
        self::assertSame('status', $success->attr('role'));
        self::assertStringContainsString('bg-success-soft', (string) $success->attr('class'));

        $danger = $crawler->filter('[data-flash-type="danger"]');
        self::assertSame('alert', $danger->attr('role'));
        self::assertStringContainsString('bg-danger-soft', (string) $danger->attr('class'));

        self::assertSame('alert', $crawler->filter('[data-flash-type="warning"]')->attr('role'));
    }

    public function testUnknownTypeFallsBackToInfoStyle(): void
    {
        $notice = $this->render(['notice' => ['Nouvelle version disponible.']])->filter('[data-flash-type="notice"]');

        self::assertSame('status', $notice->attr('role'));
        self::assertStringContainsString('bg-surface', (string) $notice->attr('class'));
    }
}
