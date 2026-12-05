# Clients

[← Sommaire](README.md)

Gestion des entreprises avec lesquelles l'équipe travaille (clients) ou espère travailler
(prospects) : liste, fiche, coordonnées, notes, archivage et historique d'activité.

## Fonctionnel

### À quoi ça sert

Chaque client a une fiche partagée par toute l'équipe : son nom, son statut commercial, ses
coordonnées générales, des notes libres et l'historique de ce qui a changé, par qui et quand.

### Informations d'un client

| Information | Obligatoire | Règles |
|---|---|---|
| Nom | Oui | 255 caractères max. En général le nom de l'entreprise. Deux clients peuvent porter le même nom. |
| Statut | Oui | **Prospect** (par défaut) ou **Client**. |
| Email | Non | Adresse générale de l'entreprise (`contact@…`), validée. |
| Téléphone | Non | Chiffres, espaces, points, tirets, parenthèses et un « + » initial ; 30 caractères max. (contrainte `App\Validator\PhoneNumber`). |
| Site web | Non | URL `http`/`https`. Saisi sans protocole (`exemple.fr`), il est complété en `https://exemple.fr`. |
| Adresse | Non | Adresse, complément, code postal, ville, pays (France par défaut). |
| Notes | Non | Texte libre, 10 000 caractères max, visible par toute l'équipe. |

Les personnes à contacter chez le client sont décrites dans [Contacts](contacts.md), ses projets
dans [Projets](projects.md). Les
identifiants légaux (SIREN, TVA) ne sont pas encore gérés.

### Parcours

- **Liste** (menu « Clients », `/clients`) : clients triés par nom, avec statut,
  [contact principal](contacts.md#contact-principal), ville et date de
  dernière modification. On peut rechercher par nom (sans tenir compte des majuscules), filtrer par
  statut et afficher les archivés. Les filtres sont dans l'URL : une recherche se partage par lien.
- **Ajouter** : le bouton « Ajouter un client » ouvre une fenêtre qui ne demande que le nom et le
  statut, puis mène à la fiche pour compléter le reste.
- **Fiche** (`/clients/{id}`) : statut, coordonnées, [contacts](contacts.md),
  [projets](projects.md) (avec « Ajouter un projet »), notes, historique.
  Actions : Modifier, Archiver ou Désarchiver, Supprimer (administrateurs).
- **Modifier** (`/clients/{id}/modifier`) : toutes les informations sauf l'archivage, qui est une
  action à part.

### Statut et archivage

Le statut et l'archivage sont indépendants :

- le **statut** dit où en est la relation commerciale (prospect ou client) ;
- l'**archivage** retire un client de la liste par défaut, sans rien perdre. Un client archivé
  garde son statut (on sait si c'était un client ou un prospect), reste consultable et modifiable,
  et peut être désarchivé à tout moment.

On archive un client avec qui on ne travaille plus ; on ne le supprime pas.

### Droits

| Action | Utilisateur | Administrateur |
|---|---|---|
| Consulter, rechercher | Oui | Oui |
| Ajouter, modifier | Oui | Oui |
| Archiver, désarchiver | Oui | Oui |
| Supprimer définitivement | Non | Oui, après confirmation |

La suppression efface aussi tous les contacts et tout l'historique du client. Elle est irréversible.
Un client qui a des [projets](projects.md) ne peut pas être supprimé : la fenêtre de suppression
l'explique, et il faut l'archiver.

### Historique

Chaque fiche affiche la date de création et de dernière modification (avec leur auteur), puis
l'historique des événements, du plus récent au plus ancien :

| Événement | Détail affiché |
|---|---|
| Client créé | — |
| Client renommé | « ancien nom » devient « nouveau nom » |
| Statut modifié | Prospect → Client |
| Coordonnées modifiées | Les champs touchés : email, téléphone, site web, adresse |
| Notes modifiées | — (le contenu des notes n'est pas copié dans l'historique) |
| Client archivé / désarchivé | — |
| Contact ajouté, modifié, supprimé, statut d'un contact modifié, contact principal modifié | Voir [Contacts](contacts.md#historique) |
| Projet créé, archivé, désarchivé, supprimé | Nom du projet, voir [Projets](projects.md#historique) |

Un enregistrement qui modifie plusieurs choses produit plusieurs événements (par exemple un
renommage et un changement de statut). Un enregistrement sans modification n'en produit aucun.

L'auteur est la personne connectée. Si son compte est supprimé plus tard, l'historique garde son
email. Une modification faite hors de l'interface (commande console, script) n'a pas d'auteur.

## Technique

### Vue d'ensemble

```text
ClientController ──(formulaires, flush)──▶ Client ──▶ table client
                                              │
                         onFlush Doctrine     ▼
                    ClientAuditListener ──▶ ClientActivity ──▶ table client_activity
```

Le contrôleur ne s'occupe jamais de l'audit : il modifie le `Client` et appelle `flush()`. Le
listener Doctrine remplit les colonnes d'audit et écrit l'historique **dans la même transaction**,
quel que soit le chemin de code (contrôleur, commande, fixtures).

### Modèle de données

**`App\Entity\Client`** (table `client`)

| Colonne | Type | Notes |
|---|---|---|
| `id` | int | Identité PostgreSQL |
| `name` | varchar(255) | |
| `status` | varchar(20) | Enum `ClientStatus` : `prospect`, `client` |
| `archived_at` | timestamp, null | Non nul = archivé. Indexé (`IDX_CLIENT_ARCHIVED_AT`) |
| `email`, `phone`, `website` | varchar, null | |
| `address_line1`, `address_line2`, `address_postal_code`, `address_city`, `address_country` | varchar, null | Embeddable `Address` ; pays en code ISO 3166-1 alpha-2 |
| `notes` | text, null | |
| `created_at`, `updated_at` | timestamp | Remplis par le listener |
| `created_by_id`, `updated_by_id` | FK `user`, null | `ON DELETE SET NULL` |
| `primary_contact_id` | FK `contact`, null | `ON DELETE SET NULL`, voir [Contacts](contacts.md#contact-principal) |

Les projets référencent le client sans action `ON DELETE` : la base refuse de supprimer un client
qui en a (voir [Projets](projects.md#modèle-de-données)).

**`App\Entity\ClientActivity`** (table `client_activity`), en ajout seul (`readOnly`)

| Colonne | Type | Notes |
|---|---|---|
| `client_id` | FK `client` | `ON DELETE CASCADE` : l'historique part avec le client |
| `type` | varchar(30) | Enum `ClientActivityType` |
| `occurred_at` | timestamp | Index `(client_id, occurred_at)` pour la chronologie |
| `actor_id` | FK `user`, null | `ON DELETE SET NULL` |
| `actor_label` | varchar(180), null | Email de l'auteur copié au moment de l'événement |
| `details` | json | Contenu selon le type, voir ci-dessous |

Contenu de `details` par type (documenté aussi dans `ClientActivityType`) :

| Type | `details` |
|---|---|
| `created`, `notes_updated`, `archived`, `restored` | `{}` |
| `renamed` | `{"from": "Acme", "to": "Acme SAS"}` |
| `status_changed` | `{"from": "prospect", "to": "client"}` (valeurs de l'enum) |
| `details_updated` | `{"fields": ["email", "phone", "website", "address"]}` (champs touchés) |
| `contact_*` | Voir [Contacts](contacts.md#historique-1) |
| `project_created`, `project_archived`, `project_restored`, `project_removed` | `{"project": "Refonte du site"}`, écrits par `ProjectAuditListener` |

Migration : `src/Migrations/Version20261126203947.php`.

### Audit : `App\Doctrine\ClientAuditListener`

Listener `onFlush` (`#[AsDoctrineListener]`), qui traite aussi les [contacts](contacts.md#historique-1) :

1. Pour chaque `Client` inséré : `markCreated()` (dates et auteur), puis un événement `created`.
2. Pour chaque `Client` modifié : lit le change set Doctrine et le traduit en événements métier
   (`name` → `renamed`, `status` → `status_changed`, `email`/`phone`/`website`/`address.*` →
   un seul `details_updated`, `notes` → `notes_updated`, `archivedAt` → `archived` ou `restored`),
   puis `markUpdated()`.
3. Recalcule les change sets (`recomputeSingleEntityChangeSet`, `computeChangeSet`) pour que
   Doctrine écrive les colonnes d'audit et les nouvelles lignes d'historique dans le même flush.

L'auteur vient du service `Security` (utilisateur connecté), rattaché à l'entity manager courant.
Sans session (console), l'auteur est `null`.

Pour suivre un nouveau champ : l'ajouter à `DETAIL_FIELDS` (coordonnées) ou créer un nouveau cas
dans `ClientActivityType` (avec `label()`, `icon()` et le format de `details`), le traiter dans
`ClientAuditListener::events()` et l'afficher dans `templates/client/_activity.html.twig`.

> Les suppressions SQL en masse (DQL `DELETE`, `UPDATE`) contournent le listener et ne sont pas
> historisées.

### Droits : `App\Security\Voter\ClientVoter`

- `access_control` exige `ROLE_USER` sur toute l'application : tout utilisateur connecté gère les
  clients.
- `CLIENT_DELETE` (`ClientVoter::DELETE`) : accordé aux seuls `ROLE_ADMIN`. Utilisé par
  `#[IsGranted]` sur l'action de suppression et par `is_granted()` dans la fiche.
- Les actions POST (archiver, désarchiver, supprimer) sont protégées par `#[IsCsrfTokenValid]`
  (jetons `client-archive-{id}` et `client-delete-{id}`). Un jeton invalide répond par une 403
  (depuis Symfony 8.2), comme ailleurs dans l'application.

### Routes : `App\Controller\ClientController`

| Route | Méthode | URL | Rôle |
|---|---|---|---|
| `client_index` | GET | `/clients` | Liste et filtres (`?q=`, `?status=`, `?archived=1`) |
| `client_new` | GET, POST | `/clients/nouveau` | Liste avec la fenêtre de création ouverte ; création |
| `client_show` | GET | `/clients/{id}` | Fiche |
| `client_edit` | GET, POST | `/clients/{id}/modifier` | Modification |
| `client_archive` | POST | `/clients/{id}/archiver` | Archivage |
| `client_restore` | POST | `/clients/{id}/desarchiver` | Désarchivage |
| `client_delete` | POST | `/clients/{id}/supprimer` | Suppression (admin), refusée si le client a des projets |

Les filtres sont liés par `#[MapQueryString]` au DTO `App\Client\ClientFilter`. Un statut inconnu
dans l'URL est ignoré (`BackedEnumNormalizer::ALLOW_INVALID_VALUES`) plutôt que de renvoyer une
404. La recherche (`ClientRepository::findByFilter()`) compare en minuscules et échappe `%` et `_` ;
elle ne tient pas compte des accents (« Zebre » ne trouve pas « Zèbre »).

### Formulaires et templates

| Fichier | Rôle |
|---|---|
| `src/Form/NewClientType.php` | Création rapide : nom, statut |
| `src/Form/ClientType.php` | Modification complète, avec `AddressType` |
| `templates/client/index.html.twig` | Liste, filtres, états vides, fenêtre de création |
| `templates/client/show.html.twig` | Fiche, actions, fenêtre de suppression |
| `templates/client/edit.html.twig` | Formulaire de modification, en sections |
| `templates/client/_badges.html.twig` | Badges statut + « Archivé » |
| `templates/client/_activity.html.twig` | Chronologie de l'historique |
| `templates/client/_contacts.html.twig` | Section « Contacts » (voir [Contacts](contacts.md)) |
| `templates/client/_projects.html.twig` | Section « Projets » (voir [Projets](projects.md)) |

Le thème de formulaire `templates/form/cairn_theme.html.twig` gère aussi les zones de texte et
les listes déroulantes. Les textes suivent la [charte](DESIGN.md) (tutoiement, confirmations au
passé).

### Tests

| Test | Couvre |
|---|---|
| `tests/Entity/ClientTest.php` | Valeurs par défaut, archivage qui garde le statut, adresse vide |
| `tests/Doctrine/ClientAuditListenerTest.php` | Colonnes d'audit, chaque type d'événement, auteur, compte supprimé, cascade |
| `tests/Controller/ClientControllerTest.php` | Parcours HTTP : liste et filtres, création, erreurs, modification, archivage, CSRF, droits de suppression |
| `tests/a11y/run.mjs` | Audit axe-core des pages clients (liste, aucun résultat, fenêtres, fiche, erreurs), en clair et en sombre |

Helpers de test : `tests/Support/ClientFixturesTrait.php` (`persistClient()`, `activitiesOf()`…).

### Évolutions possibles

- Identifiants légaux (SIREN/SIRET, TVA intracommunautaire).
- Pagination de la liste si le nombre de clients grandit.
- Recherche insensible aux accents (extension PostgreSQL `unaccent`).
- Généraliser l'historique à d'autres entités si le besoin apparaît.
