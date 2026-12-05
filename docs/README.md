# Documentation de Cairn

Porte d'entrée de la documentation fonctionnelle et technique. Chaque fonctionnalité a sa page :
ce qu'elle permet de faire (pour l'équipe), puis comment elle est construite (pour les développeurs).

Cairn est un outil interne métier, utilisé au quotidien par une petite équipe. C'est une application
Symfony 8.1 (PHP 8.4+) avec Doctrine ORM sur PostgreSQL, des pages rendues côté serveur (Twig,
Turbo, Stimulus) et Tailwind CSS. Toute l'application exige d'être connecté.

## Sommaire

| Document | Contenu |
|---|---|
| [Clients](clients.md) | Fiches clients et prospects, archivage, coordonnées, notes, historique d'activité |
| [Contacts](contacts.md) | Personnes chez un client : fonction, email, téléphones, en poste ou partie, contact principal |
| [Projets](projects.md) | Projets d'un client : statut, archivage, tags, contacts, notes, historique |
| [Charte de design](DESIGN.md) | Identité visuelle, composants, textes de l'interface, accessibilité |

À documenter : les comptes utilisateurs (invitations par email, rôles, désactivation), aujourd'hui
décrits par les tests de `tests/Controller/Admin/` et `tests/Controller/InvitationControllerTest.php`.

## Rôles

| Rôle | Peut |
|---|---|
| Utilisateur (`ROLE_USER`) | Tout ce qui concerne les clients, leurs contacts et leurs projets, sauf supprimer un client ou un projet |
| Administrateur (`ROLE_ADMIN`) | En plus : gérer les comptes utilisateurs, supprimer un client (sans projet) ou un projet |

## Démarrer

```bash
composer start   # Docker (PostgreSQL, Mailpit) + serveur Symfony sur https://127.0.0.1:8000
composer stop
composer qa      # lint, audit, standards, front, PHPStan, tests
composer a11y    # audit d'accessibilité (Playwright), à lancer explicitement
```

Si le `php.ini` de ta machine retarde la revérification des fichiers par OPcache
(`opcache.revalidate_freq` > 0), un contrôleur modifié peut rester servi dans son ancienne version
quelques minutes, et le cache de routes être reconstruit sans les nouvelles routes (erreur 500
« route does not exist »). Le serveur Symfony CLI charge un `php.ini` placé à la racine du projet,
ignoré par git : crée-le avec ces réglages, puis redémarre le serveur (`composer stop` puis
`composer start`).

```ini
opcache.validate_timestamps=1
opcache.revalidate_freq=0
```

Les conventions de code (Symfony, attributs, migrations, tests) sont dans
[`AGENTS.md`](../AGENTS.md).

### Migrations déplacées dans `src/Migrations`

Depuis la montée vers Symfony 8.2, les migrations sont dans `src/Migrations` (espace de noms
`App\Migrations`) et sont des services. Une base créée avant ce changement garde les anciens noms
de versions (`DoctrineMigrations\…`) : il faut les renommer une fois, sans rejouer les migrations.
Seules les versions déjà exécutées sont renommées (la suppression échoue pour les autres).

```bash
for f in src/Migrations/Version*.php; do
    v=$(basename "$f" .php)
    php bin/console doctrine:migrations:version "DoctrineMigrations\\$v" --delete -n \
        && php bin/console doctrine:migrations:version "App\\Migrations\\$v" --add -n
done
php bin/console doctrine:migrations:status   # 0 « Executed Unavailable », 0 « New »
```

Ajouter `--env=test` pour la base de test. À faire aussi en production avant le premier
`doctrine:migrations:migrate` qui suit le déploiement.

## Écrire la documentation

- Une page par fonctionnalité, en français, nommée d'après la fonctionnalité (`clients.md`) et
  ajoutée au sommaire ci-dessus.
- Plan conseillé : **Fonctionnel** (à quoi ça sert, parcours, règles métier, droits) puis
  **Technique** (modèle de données, routes, composants, tests, évolutions possibles).
- Mettre la page à jour dans le même commit que le code qu'elle décrit.
