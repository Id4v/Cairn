# Projets

[← Sommaire](README.md) · voir aussi [Clients](clients.md), [Contacts](contacts.md)

Le travail mené (ou espéré) pour un client : où il en est, qui le suit chez le client, et ce que
l'équipe en sait, note après note.

## Fonctionnel

### Informations d'un projet

| Information | Obligatoire | Règles |
|---|---|---|
| Client | Oui | Choisi à la création, ne change plus ensuite. |
| Nom | Oui | 255 caractères max. Deux projets peuvent porter le même nom. |
| Statut | Oui | Voir ci-dessous. **En discussion** par défaut. |
| Description | Non | Texte libre, 10 000 caractères max : contexte, périmètre, objectifs. |
| Contacts | Non | Des contacts du client, dont un contact principal facultatif. |
| Notes | Non | Autant que nécessaire, datées et signées. |

### Statut

| Statut | Quand |
|---|---|
| **En discussion** | Phase commerciale : rien n'est signé (un devis a pu être envoyé). |
| **En cours** | Le projet est signé, le travail avance. |
| **En attente** | Le projet est en pause : à cause du client, de l'équipe ou d'un événement extérieur. |
| **Terminé** | Le projet est fini : plus de demande en cours, rien en attente. |

Chaque statut a un badge avec une icône et son libellé (jamais la couleur seule).

### Statut et archivage

Comme pour les clients, ils sont indépendants : l'**archivage** retire un projet de la liste par
défaut sans rien perdre. Un projet archivé garde son statut, reste consultable et modifiable, et se
désarchive à tout moment. Archiver un client n'archive pas ses projets.

### Parcours

- **Liste** (menu « Projets », `/projets`) : projets triés par nom, avec client, statut, contact
  principal et date de dernière modification. Recherche par nom, filtres par client (ceux qui ont
  des projets) et par statut, affichage des archivés. Les filtres sont dans l'URL.
- **Ajouter** : le bouton « Ajouter un projet » ouvre une fenêtre qui demande le nom, le client et
  le statut. Depuis la fiche d'un client (section « Projets »), le client est déjà choisi.
- **Fiche** (`/projets/{id}`) : statut, client, description, contacts, notes, historique. Actions :
  Modifier, Archiver ou Désarchiver, Supprimer (administrateurs).
- **Modifier** (`/projets/{id}/modifier`) : nom, statut, description.
- **Fiche client** : la section « Projets » liste ses projets, en cours d'abord puis archivés.

### Contacts du projet

Les contacts d'un projet sont des [contacts du client](contacts.md) :

- **Ajouter au projet** : la liste propose les personnes **en poste** chez le client qui ne sont pas
  encore sur le projet.
- **Nouveau contact** : crée le contact chez le client et l'ajoute au projet dans la foulée (avec
  la case « Contact principal du projet »).
- **Retirer du projet** (icône) : la personne reste dans les contacts du client.
- **Modifier** (crayon) : ouvre le formulaire du contact, sur la fiche client.
- **Contact principal du projet** : un au plus, choisi avec l'étoile parmi les contacts du projet en
  poste. Il est indépendant du contact principal du client.
- Une personne qui quitte l'entreprise reste sur le projet (grisée) mais n'en est plus le contact
  principal. Supprimer un contact le retire de tous ses projets.

### Notes

Les notes gardent la trace des échanges, décisions et choses à faire, de la plus récente à la plus
ancienne. Chacune affiche son auteur et sa date, et « Modifiée le … par … » si elle a été changée.

- On ajoute une note en bas de la fiche (formulaire « Nouvelle note »).
- Tout utilisateur connecté modifie ou supprime n'importe quelle note ; la modification est signée
  du nom de la personne qui l'a faite, l'auteur d'origine reste affiché.
- La suppression demande une confirmation et est définitive. L'historique du projet en garde la
  trace, sans le contenu.

### Droits

| Action | Utilisateur | Administrateur |
|---|---|---|
| Consulter, rechercher | Oui | Oui |
| Ajouter, modifier, archiver, désarchiver | Oui | Oui |
| Gérer les contacts et les notes | Oui | Oui |
| Supprimer définitivement | Non | Oui, après confirmation |

La suppression efface le projet, ses notes et son historique ; l'historique du client garde la
trace « Projet supprimé ». Un **client qui a des projets ne peut pas être supprimé** : on l'archive.

### Historique

La fiche affiche la création et la dernière modification (avec leur auteur), puis les événements
du plus récent au plus ancien :

| Événement | Détail affiché |
|---|---|
| Projet créé | — |
| Projet renommé | « ancien nom » devient « nouveau nom » |
| Statut modifié | En discussion → En cours |
| Description modifiée | — (le contenu n'est pas copié) |
| Projet archivé / désarchivé | — |
| Contact ajouté au projet / retiré du projet | Nom du contact |
| Contact principal modifié | Nouveau contact principal, « ancien → nouveau », ou « X n'est plus contact principal » |
| Note ajoutée / modifiée / supprimée | — (le contenu n'est pas copié) |

L'historique du **client** reçoit « Projet créé », « Projet archivé », « Projet désarchivé » et
« Projet supprimé », avec le nom du projet. Les autres changements d'un projet ne modifient pas la
date de dernière modification du client.

## Technique

### Modèle de données

**`App\Entity\Project`** (table `project`)

| Colonne | Type | Notes |
|---|---|---|
| `client_id` | FK `client` | Sans action `ON DELETE` : la base refuse de supprimer un client qui a des projets |
| `name` | varchar(255) | |
| `description` | text, null | |
| `status` | varchar(20) | Enum `ProjectStatus` : `discussion`, `in_progress`, `on_hold`, `done` |
| `archived_at` | timestamp, null | Indexé (`IDX_PROJECT_ARCHIVED_AT`) |
| `primary_contact_id` | FK `contact`, null | `ON DELETE SET NULL` |
| `created_at`, `updated_at`, `created_by_id`, `updated_by_id` | | Remplis par le listener ; FK `user` en `SET NULL` |

**`project_contact`** : table de jointure (`Project::$contacts`, côté propriétaire ; inverse
`Contact::$projects`), `ON DELETE CASCADE` des deux côtés.

**`App\Entity\ProjectNote`** (table `project_note`) : `project_id` (`ON DELETE CASCADE`),
`content` (text), colonnes d'audit comme le projet. Index `(project_id, created_at)`.

**`App\Entity\ProjectActivity`** (table `project_activity`), en ajout seul (`readOnly`), construite
comme `ClientActivity` : `project_id` (`ON DELETE CASCADE`), `type` (enum `ProjectActivityType`),
`occurred_at`, `actor_id`, `actor_label`, `details` (json, format documenté dans l'enum).

Règles portées par l'entité :

- `new Project($client)` : le client est obligatoire et ne change plus ; le projet s'ajoute à
  `Client::$projects`.
- `addContact()` refuse un contact d'un autre client ; `removeContact()` retire aussi le rôle de
  contact principal ; `setPrimaryContact()` exige un contact du projet, en poste.
- `Contact::setStatus(Left)` retire le rôle de contact principal sur ses projets.

La création passe par le DTO `App\Project\NewProject` (formulaire `NewProjectType`) : un `Project`
ne peut pas exister sans client, il est construit une fois le formulaire valide.

Migrations : `migrations/Version20261127200559.php` (projets, contacts, historique),
`migrations/Version20261127201614.php` (notes).

### Audit : `App\Doctrine\ProjectAuditListener`

Listener `onFlush`, à côté de `ClientAuditListener` :

1. `Project` inséré : `markCreated()`, `created` dans son historique, `project_created` dans celui
   du client.
2. Contacts ajoutés (mises à jour de la collection `contacts`) : `contact_added`.
3. `Project` modifié : `renamed`, `status_changed`, `description_updated`,
   `primary_contact_changed`, `archived`/`restored` (et `project_archived`/`project_restored` côté
   client).
4. Contacts retirés : `contact_removed`. Les ajouts passent avant les changements de champs et les
   retraits après, pour lire « ajouté, puis contact principal » et « n'est plus contact principal,
   puis retiré ».
5. `ProjectNote` insérée, modifiée (`content`) ou supprimée : audit de la note et `note_added`,
   `note_updated`, `note_removed`.
6. `Project` supprimé : `project_removed` côté client.

Tout événement fait avancer `updatedAt/By` du projet (sauf à sa création). Pour la suppression
d'un contact, `ContactController` retire d'abord le contact de ses projets, pour que leur
historique le dise (la cascade SQL seule ne passe pas par Doctrine).

### Droits : `App\Security\Voter\ProjectVoter`

`PROJECT_DELETE` est réservé à `ROLE_ADMIN`. Les actions POST sont protégées par
`#[IsCsrfTokenValid]` : `project-archive-{id}`, `project-delete-{id}`,
`project-contact-primary-{projet}-{contact}`, `project-contact-remove-{projet}-{contact}`,
`project-note-delete-{id}` ; les formulaires Symfony ont leur propre jeton.

`ClientController::delete()` refuse un client qui a des projets (message d'avertissement) ; la
fenêtre de suppression de la fiche client l'explique au lieu de proposer la suppression.

### Routes

| Route | Méthode | URL | Rôle |
|---|---|---|---|
| `project_index` | GET | `/projets` | Liste et filtres (`?q=`, `?status=`, `?client=`, `?archived=1`) |
| `project_new` | GET, POST | `/projets/nouveau` (`?client={id}` depuis une fiche client) | Fenêtre de création ouverte ; création |
| `project_show` | GET | `/projets/{id}` | Fiche |
| `project_edit` | GET, POST | `/projets/{id}/modifier` | Modification |
| `project_archive`, `project_restore` | POST | `/projets/{id}/archiver`, `/desarchiver` | Archivage |
| `project_delete` | POST | `/projets/{id}/supprimer` | Suppression (admin) |
| `project_note_new` | POST | `/projets/{id}/notes` | Ajout d'une note ; en cas d'erreur, la fiche est réaffichée (422) |
| `project_note_edit` | GET, POST | `/projets/{projectId}/notes/{id}/modifier` | Modification d'une note |
| `project_note_delete` | POST | `/projets/{projectId}/notes/{id}/supprimer` | Suppression d'une note |
| `project_contact_add` | POST | `/projets/{projectId}/contacts` | Ajout d'un contact du client |
| `project_contact_new` | GET, POST | `/projets/{projectId}/contacts/nouveau` | Création d'un contact du client, ajouté au projet |
| `project_contact_toggle_primary` | POST | `/projets/{projectId}/contacts/{id}/principal` | Contact principal du projet |
| `project_contact_remove` | POST | `/projets/{projectId}/contacts/{id}/retirer` | Retrait du projet |

Contrôleurs : `ProjectController`, `ProjectContactController`, `ProjectNoteController`. Une note
est chargée avec son projet (`MapEntity` sur `id` et `projectId`) ; un contact qui n'est pas sur le
projet donne une 404.

### Formulaires et templates

| Fichier | Rôle |
|---|---|
| `src/Form/NewProjectType.php` | Création rapide : nom, client (sauf option `fixed_client`), statut |
| `src/Form/ProjectType.php` | Modification : nom, statut, description |
| `src/Form/AddProjectContactType.php` | Choix d'un contact en poste du client, absent du projet |
| `src/Form/ProjectNoteType.php` | Contenu d'une note |
| `src/Form/ContactType.php` | Réutilisé, avec les options `primary_label` et `primary_help` |
| `templates/project/index.html.twig` | Liste, filtres, états vides |
| `templates/project/_new_dialog.html.twig` | Fenêtre de création (liste et fiche client) |
| `templates/project/show.html.twig` | Fiche, actions, fenêtre de suppression |
| `templates/project/_contacts.html.twig`, `_notes.html.twig` | Sections de la fiche |
| `templates/project/_badges.html.twig`, `_activity.html.twig` | Badges statut/archivé, historique |
| `templates/project/edit.html.twig`, `note_edit.html.twig` | Modification du projet, d'une note |
| `templates/client/_projects.html.twig` | Section « Projets » de la fiche client |
| `templates/contact/form.html.twig` | Formulaire de contact, avec `back_url`, `back_label`, `intro`, `submit_label` pour le parcours projet |

Les boutons d'action d'une note sont nommés par le début de son texte (« Modifier la note
« Appel avec Jeanne. » ») : deux notes écrites la même minute restent distinguables au lecteur
d'écran.

### Tests

| Test | Couvre |
|---|---|
| `tests/Entity/ProjectTest.php` | Valeurs par défaut, archivage, règles des contacts et du contact principal, tri |
| `tests/Doctrine/ProjectAuditListenerTest.php` | Audit, chaque événement, ordre des événements de contact, historique du client, suppression, refus SQL de supprimer un client avec projets |
| `tests/Controller/ProjectControllerTest.php` | Liste et filtres, création (liste et fiche client), erreurs, modification, archivage, CSRF, droits de suppression |
| `tests/Controller/ProjectContactControllerTest.php` | Contacts proposés, contact d'un autre client refusé, création depuis le projet, contact principal, retrait, 404, suppression d'un contact |
| `tests/Controller/ProjectNoteControllerTest.php` | Ajout, erreur, modification signée, suppression, note d'un autre projet (404), cascade |
| `tests/Controller/ClientControllerTest.php` | Section « Projets » de la fiche client, suppression refusée |
| `tests/a11y/run.mjs` | Liste, fiche (pleine et vide), fenêtres, erreurs, formulaires contact et note |

Helpers : `tests/Support/ProjectFixturesTrait.php` (`persistProject()`, `persistContact()`,
`projectActivitiesOf()`…). `ClientFixturesTrait::removeAllClients()` supprime d'abord les projets.

### Évolutions possibles

- Dates du projet (signature, échéance) et montant du devis.
- Tableau de bord par statut (projets en attente depuis longtemps).
- Mise en forme des notes (Markdown) et pièces jointes.
