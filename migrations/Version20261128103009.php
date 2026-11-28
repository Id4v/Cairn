<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Notes of a project become rich text (HTML): the existing plain text notes are escaped and kept
 * as one paragraph, with their line breaks.
 */
final class Version20261128103009 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Notes of a project as rich text (HTML)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            UPDATE project_note
            SET content = '<p>' || replace(
                replace(replace(replace(replace(replace(content, E'\r', ''), '&', '&amp;'), '<', '&lt;'), '>', '&gt;'), '"', '&quot;'),
                E'\n', '<br>'
            ) || '</p>'
            WHERE content !~* '</?(p|br|strong|em|u|s|ul|ol|li|blockquote|code|a)(\s[^>]*)?/?>'
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('The formatting of rich text notes cannot be turned back into plain text.');
    }
}
