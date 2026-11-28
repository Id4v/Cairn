<?php

namespace App\Tests\Text;

use App\Text\RichText;
use PHPUnit\Framework\TestCase;

final class RichTextTest extends TestCase
{
    public function testPlainTextIsEscapedIntoParagraphs(): void
    {
        self::assertTrue(RichText::isPlainText("Une ligne\navec 3 < 5"));
        self::assertFalse(RichText::isPlainText('<p>Déjà du HTML</p>'));
        self::assertTrue(RichText::isPlainText('Appel avec <Jeanne> et <b>'), 'Only the tags of the editor mean HTML.');
        self::assertSame("<p>a &lt; b<br>\nc</p><p>d</p>", RichText::fromPlainText("a < b\r\nc\n\n\nd\n"));
        self::assertSame('', RichText::fromPlainText("  \n "));
    }

    public function testHtmlGivesOneLinePerBlock(): void
    {
        self::assertSame("Appel important\nDevis\nRelance", RichText::toPlainText('<p>Appel <strong>important</strong></p><ul><li><p>Devis</p></li><li>Relance</li></ul>'));
        self::assertSame('', RichText::toPlainText('<p></p><p><em> </em></p>'));
        self::assertSame('Paul & Jeanne', RichText::toPlainText('<p>Paul &amp; Jeanne</p>'));
    }
}
