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
| [Contacts](contacts.md) | Personnes chez un client : fonction, email, téléphones, en poste ou partie |
| [Charte de design](DESIGN.md) | Identité visuelle, composants, textes de l'interface, accessibilité |

À documenter : les comptes utilisateurs (invitations par email, rôles, désactivation), aujourd'hui
décrits par les tests de `tests/Controller/Admin/` et `tests/Controller/InvitationControllerTest.php`.

## Rôles

| Rôle | Peut |
|---|---|
| Utilisateur (`ROLE_USER`) | Tout ce qui concerne les clients et leurs contacts, sauf supprimer un client |
| Administrateur (`ROLE_ADMIN`) | En plus : gérer les comptes utilisateurs, supprimer un client |

## Démarrer

```bash
composer start   # Docker (PostgreSQL, Mailpit) + serveur Symfony sur https://127.0.0.1:8000
composer stop
composer qa      # lint, audit, standards, front, PHPStan, tests, accessibilité
```

Les conventions de code (Symfony, attributs, migrations, tests) sont dans
[`AGENTS.md`](../AGENTS.md).

## Écrire la documentation

- Une page par fonctionnalité, en français, nommée d'après la fonctionnalité (`clients.md`) et
  ajoutée au sommaire ci-dessus.
- Plan conseillé : **Fonctionnel** (à quoi ça sert, parcours, règles métier, droits) puis
  **Technique** (modèle de données, routes, composants, tests, évolutions possibles).
- Mettre la page à jour dans le même commit que le code qu'elle décrit.
