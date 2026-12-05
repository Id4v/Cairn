# Projets

[← Sommaire](README.md) · voir aussi [Clients](clients.md), [Contacts](contacts.md)

Le travail mené (ou espéré) pour un client : où il en est, qui le suit chez le client, comment on
le classe (tags) et ce que l'équipe en sait, note après note.

## Fonctionnel

### Informations d'un projet

| Information | Obligatoire | Règles |
|---|---|---|
| Client | Oui | Choisi à la création, ne change plus ensuite. |
| Nom | Oui | 255 caractères max. Deux projets peuvent porter le même nom. |
| Statut | Oui | Voir ci-dessous. **En discussion** par défaut. |
| Description | Non | Texte libre, 10 000 caractères max : contexte, périmètre, objectifs. |
| Tags | Non | Autant que nécessaire, choisis parmi les tags existants ou créés à la volée. |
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

- **Liste** (menu « Projets », `/projets`) : projets triés par nom, avec leurs tags, client,
  statut, contact principal et date de dernière modification. Recherche par nom du projet ou d'un
  de ses tags, filtres par client et par tag (ceux qui ont des projets), par statut, affichage des
  archivés. Les filtres sont dans l'URL.
- **Ajouter** : le bouton « Ajouter un projet » ouvre une fenêtre qui demande le nom, le client et
  le statut. Depuis la fiche d'un client (section « Projets »), le client est déjà choisi.
- **Fiche** (`/projets/{id}`) : statut, client, tags, description, contacts, notes, historique.
  Actions : Modifier, Archiver ou Désarchiver, Supprimer (administrateurs).
- **Modifier** (`/projets/{id}/modifier`) : nom, statut, description.
- **Fiche client** : la section « Projets » liste ses projets, en cours d'abord puis archivés.

### Tags

Un tag est un simple nom (« Site vitrine », « Appel d'offres », « Maintenance ») qui sert à classer
et retrouver les projets.

- **Sur la fiche du projet**, carte « Tags » : le champ propose les tags existants dès qu'on tape ;
  on en choisit un avec les flèches et **Entrée** (ou un clic). Un nom qui n'existe pas encore est
  proposé en « Créer le tag … » : **Entrée** le crée. L'espace fait partie du nom, et **Tab** passe
  au champ suivant sans rien ajouter. La croix d'un tag le retire. « Enregistrer les tags »
  enregistre le tout.
- Les majuscules et les espaces en trop ne créent pas de doublon : « site  VITRINE » retrouve
  « Site vitrine ». Un nom fait 50 caractères au plus.
- **Retrouver les projets d'un tag** : cliquer un tag (en-tête de la fiche ou liste) ouvre la liste
  filtrée sur ce tag ; la liste a aussi un filtre « Tag », et la recherche porte sur les noms de tags.
- Un tag retiré de tous ses projets reste proposé ; il n'y a pas encore d'écran pour renommer ou
  supprimer les tags.

### Contacts du projet

Les contacts d'un projet sont des [contacts du client](contacts.md). Tout passe par le bouton
**« Ajouter un contact »**, qui ouvre une fenêtre :

- **Chercher** : la liste montre les personnes **en poste** chez le client qui ne sont pas encore
  sur le projet (nom, fonction, email). Taper filtre la liste (nom, prénom, fonction ou email, sans
  tenir compte des accents) ; un clic, ou Entrée pour le premier résultat, ajoute la personne au
  projet et ferme la fenêtre.
- **Créer** : « Créer « … » comme nouveau contact » (ou Entrée quand rien ne correspond) passe à un
  formulaire court, prénom et nom repris de la recherche : fonction, email, un téléphone, case
  « Contact principal du projet ». Le contact est créé chez le client et ajouté au projet. Les
  autres numéros s'ajoutent sur sa fiche. « Retour » revient à la recherche ; en cas d'erreur, la
  fenêtre se rouvre sur le formulaire.
- **Retirer du projet** (icône) : la personne reste dans les contacts du client.
- **Modifier** (crayon) : ouvre le formulaire du contact, sur la fiche client.
- **Contact principal du projet** : un au plus, choisi avec l'étoile parmi les contacts du projet en
  poste. Il est indépendant du contact principal du client.
- Une personne qui quitte l'entreprise reste sur le projet (grisée) mais n'en est plus le contact
  principal. Supprimer un contact le retire de tous ses projets.

### Notes

Les notes gardent la trace des échanges, décisions et choses à faire. Elles s'affichent en **fil
chronologique** (timeline verticale), de la plus récente à la plus ancienne, regroupées par jour
(« Aujourd'hui », « Hier », « 12 novembre »). Chaque note est une carte posée sur le fil, avec les
initiales de son auteur (tirées de son email : `jeanne.martin@…` donne « JM »), l'heure, et « modifiée
le … par … » si elle a été changée. Une note longue est repliée, avec « Afficher la suite ». Les
boutons Modifier et Supprimer apparaissent au survol ou au clavier (toujours sur écran tactile).

- On ajoute une note depuis **la carte en pointillés « Ajouter une note… »** en tête du fil : un
  clic (ou Entrée) l'ouvre sur place ; « Annuler » ou Échap la referme en gardant le brouillon.
  La note s'écrit avec un **éditeur de texte mis en forme** : gras, italique, liste à puces ou numérotée, citation, lien (barre d'outils ou
  raccourcis Ctrl+B, Ctrl+I ; « - » ou « 1. » en début de ligne démarre une liste). Ctrl+Entrée
  enregistre.
- **Modifier une note se fait sur place** : le crayon remplace la note par l'éditeur, au même
  endroit de la fiche ; « Enregistrer » (ou Ctrl+Entrée) et « Annuler » la réaffichent sans quitter
  la page. Sans JavaScript, le crayon mène à une page dédiée.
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
| Tag ajouté / retiré | Nom du tag |
| Contact ajouté au projet / retiré du projet | Nom du contact |
| Contact principal modifié | Nouveau contact principal, « ancien → nouveau », ou « X n'est plus contact principal » |
| Note ajoutée / modifiée / supprimée | — (le contenu n'est pas copié) |

Les 8 événements les plus récents sont affichés ; « Voir tout (N de plus) » déroule les autres
(`assets/controllers/show_more_controller.js`, aussi utilisé pour l'historique du client).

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

**`App\Entity\Tag`** (table `tag`) : `name` (varchar(50), nettoyé : espaces en trop retirés) et
`normalized_name` (en minuscules, contrainte unique `UNIQ_TAG_NORMALIZED_NAME`) : deux tags ne
peuvent pas ne différer que par la casse ou les espaces. `Tag::clean()` et `Tag::normalize()`
portent ces règles. **`project_tag`** : table de jointure (`Project::$tags`, `cascade: ['persist']`
pour enregistrer les tags créés à la volée), `ON DELETE CASCADE` des deux côtés.
`Project::addTag()` ignore un tag de même nom déjà présent.

**`project_contact`** : table de jointure (`Project::$contacts`, côté propriétaire ; inverse
`Contact::$projects`), `ON DELETE CASCADE` des deux côtés.

**`App\Entity\ProjectNote`** (table `project_note`) : `project_id` (`ON DELETE CASCADE`),
`content` (text, **HTML nettoyé**, 20 000 caractères max mise en forme comprise), colonnes d'audit
comme le projet. Index `(project_id, created_at)`. `getPlainText()` et `getExcerpt()` donnent le
texte sans balises (libellés des boutons d'une note).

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

Migrations : `src/Migrations/Version20261127200559.php` (projets, contacts, historique),
`src/Migrations/Version20261127201614.php` (notes), `src/Migrations/Version20261127203924.php` (tags).

### Fil des notes

Le fil commence par la carte d'ajout (`assets/controllers/note_composer_controller.js`) : le
formulaire est déjà dans la page, le contrôleur le masque derrière la carte et l'affiche au clic,
sans requête. Sans JavaScript, ou après une erreur de validation (valeur `open`), le formulaire est
affiché directement. Sans note, la carte sert d'état vide.

`templates/project/_notes.html.twig` regroupe les notes par jour de création (clé `d<Y-m-d>`, pour
garder l'ordre des jours), avec un `<h3>` par jour (`format_datetime`, en français) et une liste
`border-l` dont chaque élément porte la pastille d'initiales. Le repli des notes longues est fait
par `assets/controllers/collapsible_controller.js` (hauteur max 240 px, seulement si la note
dépasse de 25 % ; bouton `aria-expanded`).

### Modification sur place (Turbo Frame)

Chaque note de la fiche est dans un `<turbo-frame id="note-{id}">` (`_notes.html.twig`), et la page
de modification (`note_edit.html.twig`, route `project_note_edit`) place son formulaire dans un
frame du même id. Turbo charge donc le formulaire à la place de la note ; après l'enregistrement,
la redirection vers la fiche fournit le frame à jour. Le formulaire a une `action` explicite (sans
elle, il posterait vers l'URL de la fiche) ; dans un frame (en-tête `Turbo-Frame`), il est plus
compact et n'ajoute pas de message flash, qui serait consommé sans être vu. Seule la note est
rafraîchie : l'historique de la fiche se met à jour au prochain chargement.

### Éditeur des notes (Tiptap)

Symfony UX n'a pas d'éditeur de texte riche : le champ utilise [Tiptap](https://tiptap.dev)
(`@tiptap/core`, `@tiptap/starter-kit`), qui produit du HTML.

- **Rendu** : `ProjectNoteType` donne au champ `block_prefix: 'rich_text'` ; le bloc
  `rich_text_widget` de `templates/form/cairn_theme.html.twig` affiche la barre d'outils (icônes
  Lucide, masquée sans JavaScript), la zone d'édition et le `<textarea>`, qui reste le champ envoyé.
- **`assets/controllers/rich_text_controller.js`** (Stimulus, chargé à la demande :
  `stimulusFetch: 'lazy'`, Tiptap n'est téléchargé que sur les pages avec un éditeur) : crée
  l'éditeur (sans titres, blocs de code ni lignes horizontales), recopie le HTML dans le
  `<textarea>` à chaque frappe, met à jour l'état des boutons, Ctrl+Entrée envoie le formulaire. Un
  clic sur un bouton garde le focus dans l'éditeur.
- **Sécurité** : le HTML est nettoyé à l'envoi (option `sanitize_html` du champ, sanitizer
  `app.rich_text` de `config/packages/html_sanitizer.yaml`, `symfony/html-sanitizer`) et à
  l'affichage (filtre Twig `sanitize_html`). Seules les balises de la barre d'outils passent ; un
  lien ne peut viser que `http`, `https`, `mailto` ou `tel` et s'ouvre dans un nouvel onglet.
- **Sans JavaScript**, le `<textarea>` envoie du texte brut : `App\Text\RichText::fromPlainText()`
  le convertit en paragraphes (le texte n'est considéré comme du HTML que s'il contient une balise
  de l'éditeur). Un éditeur vide (`<p></p>`) compte comme une note vide.
- **Affichage** : classe `.rich-text` (`assets/styles/app.css`) pour les marges, puces, citations
  et liens, avec les tokens.
- Les notes écrites avant l'éditeur ont été converties en HTML par
  `src/Migrations/Version20261128103009.php` (irréversible).

### Champ de tags (Symfony UX Autocomplete)

`App\Form\TagsType` (parent `ChoiceType`, `multiple`, `autocomplete: true`) s'appuie sur
[Symfony UX Autocomplete](https://ux.symfony.com/autocomplete) (Tom Select) :

- **Choix** : les noms des tags existants, chargés dans la page (pas d'URL distante : la liste
  reste courte). Un chargeur de choix maison accepte n'importe quel nom soumis, et un transformer
  de modèle convertit les noms en `Tag` : existant d'abord (via `TagRepository::findByNames()`, par
  nom normalisé), nouveau sinon. Un nom de plus de 50 caractères donne une erreur de formulaire.
- **Options Tom Select** : `create: true` (Entrée crée), `selectOnTab: false` (Tab garde son rôle),
  `createOnBlur: false`, `persist: false`, et `refreshThrottle: 0` : avec le délai par défaut de
  300 ms, Entrée tapé juste après un mot validait la suggestion surlignée pour les lettres
  précédentes.
- **`assets/controllers/tag_field_controller.js`** (Stimulus, placé avant le contrôleur
  d'autocomplete sur le `<select>`) : ajoute `role="option"` à l'entrée « Créer le tag … » (sinon
  `aria-selected` y est invalide pour axe-core), nomme la croix « Retirer ce tag », et **rend le
  focus au champ** après la création d'un tag : la nouvelle `<option>` fait reconstruire Tom Select
  par UX Autocomplete (`resetTomSelect`), ce qui laissait le focus sur `<body>`.
- Le `<select>` d'origine, masqué par Tom Select, garde un nom (`aria-label`), le `<label>` visible
  pointant sur le champ de saisie de Tom Select.
- Styles : `tom-select.default.css` (importé par `assets/controllers.json`) pour la structure, et
  les règles `.ts-*` de `assets/styles/app.css` pour les couleurs, avec les tokens (deux thèmes).

`ProjectTagsType` (le seul champ `tags`) est rendu sur la fiche par
`templates/project/_tags_form.html.twig` et posté vers `project_tags` ; les tags ne sont pas dans
le formulaire « Modifier ».

### Audit : `App\Doctrine\ProjectAuditListener`

Listener `onFlush`, à côté de `ClientAuditListener` :

1. `Project` inséré : `markCreated()`, `created` dans son historique, `project_created` dans celui
   du client.
2. Contacts ajoutés (mises à jour de la collection `contacts`) : `contact_added`.
3. `Project` modifié : `renamed`, `status_changed`, `description_updated`,
   `primary_contact_changed`, `archived`/`restored` (et `project_archived`/`project_restored` côté
   client).
4. Tags ajoutés ou retirés (collection `tags`) : `tag_added`, `tag_removed`.
5. Contacts retirés : `contact_removed`. Les ajouts passent avant les changements de champs et les
   retraits après, pour lire « ajouté, puis contact principal » et « n'est plus contact principal,
   puis retiré ».
6. `ProjectNote` insérée, modifiée (`content`) ou supprimée : audit de la note et `note_added`,
   `note_updated`, `note_removed`.
7. `Project` supprimé : `project_removed` côté client.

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
| `project_index` | GET | `/projets` | Liste et filtres (`?q=`, `?status=`, `?client=`, `?tag=`, `?archived=1`) |
| `project_new` | GET, POST | `/projets/nouveau` (`?client={id}` depuis une fiche client) | Fenêtre de création ouverte ; création |
| `project_show` | GET | `/projets/{id}` | Fiche |
| `project_edit` | GET, POST | `/projets/{id}/modifier` | Modification |
| `project_archive`, `project_restore` | POST | `/projets/{id}/archiver`, `/desarchiver` | Archivage |
| `project_delete` | POST | `/projets/{id}/supprimer` | Suppression (admin) |
| `project_tags` | POST | `/projets/{id}/tags` | Enregistre les tags ; en cas d'erreur, la fiche est réaffichée (422) |
| `project_note_new` | POST | `/projets/{id}/notes` | Ajout d'une note ; en cas d'erreur, la fiche est réaffichée (422) |
| `project_note_edit` | GET, POST | `/projets/{projectId}/notes/{id}/modifier` | Modification d'une note |
| `project_note_delete` | POST | `/projets/{projectId}/notes/{id}/supprimer` | Suppression d'une note |
| `project_contact_add` | POST | `/projets/{projectId}/contacts` | Ajout d'un contact du client |
| `project_contact_create` | POST | `/projets/{id}/contacts/creer` | Création d'un contact du client depuis la fenêtre, ajouté au projet ; en cas d'erreur, la fiche est réaffichée fenêtre ouverte (422) |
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
| `src/Form/AddProjectContactType.php` | Contacts en poste du client absents du projet (boutons de la fenêtre, valeur = id) |
| `src/Form/QuickContactType.php` | Création courte d'un contact (un téléphone, case contact principal) |
| `assets/controllers/contact_picker_controller.js` | Fenêtre « Ajouter un contact » : filtre, étapes recherche et création |
| `src/Form/ProjectNoteType.php` | Contenu d'une note |
| `src/Form/TagsType.php`, `ProjectTagsType.php` | Champ de tags à suggestions, formulaire des tags de la fiche |
| `src/Form/ContactType.php` | Réutilisé, avec les options `primary_label` et `primary_help` |
| `templates/project/index.html.twig` | Liste, filtres, états vides |
| `templates/project/_new_dialog.html.twig` | Fenêtre de création (liste et fiche client) |
| `templates/project/show.html.twig` | Fiche, actions, fenêtre de suppression |
| `templates/project/_contacts.html.twig`, `_notes.html.twig` | Sections de la fiche |
| `templates/project/_badges.html.twig`, `_activity.html.twig` | Badges statut/archivé, historique |
| `templates/project/_tags.html.twig`, `_tags_form.html.twig` | Tags en liens vers la liste filtrée, carte « Tags » de la fiche |
| `templates/project/edit.html.twig`, `note_edit.html.twig` | Modification du projet, d'une note |
| `templates/client/_projects.html.twig` | Section « Projets » de la fiche client |
| `templates/contact/form.html.twig` | Formulaire complet d’un contact (fiche client), paramétrable : `back_url`, `back_label`, `intro`, `submit_label` |

Les boutons d'action d'une note sont nommés par le début de son texte (« Modifier la note
« Appel avec Jeanne. » ») : deux notes écrites la même minute restent distinguables au lecteur
d'écran.

### Tests

| Test | Couvre |
|---|---|
| `tests/Entity/ProjectTest.php` | Valeurs par défaut, archivage, règles des contacts et du contact principal, tri, noms de tags |
| `tests/Doctrine/ProjectAuditListenerTest.php` | Audit, chaque événement, ordre des événements de contact, historique du client, suppression, refus SQL de supprimer un client avec projets |
| `tests/Controller/ProjectControllerTest.php` | Liste et filtres (dont tag et recherche par tag), création (liste et fiche client), erreurs, modification, tags (existants, créés, doublons, trop longs), archivage, CSRF, droits de suppression |
| `tests/Controller/ProjectContactControllerTest.php` | Contacts proposés dans la fenêtre, contact d'un autre client refusé, création depuis la fenêtre et erreurs, contact principal, retrait, 404, suppression d'un contact |
| `tests/Controller/ProjectNoteControllerTest.php` | Ajout, erreur, modification sur place (Turbo Frame), HTML conservé et nettoyé, texte brut sans JavaScript, éditeur vide, modification signée, suppression, note d'un autre projet (404), cascade |
| `tests/Text/RichTextTest.php` | Texte brut ↔ HTML |
| `tests/Controller/ClientControllerTest.php` | Section « Projets » de la fiche client, suppression refusée |
| `tests/a11y/run.mjs` | Liste (dont filtre par tag), fiche (pleine et vide), suggestions et création de tag, fenêtres, erreurs, formulaires contact et note |

Helpers : `tests/Support/ProjectFixturesTrait.php` (`persistProject()`, `persistContact()`,
`projectActivitiesOf()`…). `ClientFixturesTrait::removeAllClients()` supprime d'abord les projets.

### Évolutions possibles

- Écran de gestion des tags (renommer, fusionner, supprimer les tags inutilisés).
- Filtrer sur plusieurs tags à la fois.
- Dates du projet (signature, échéance) et montant du devis.
- Tableau de bord par statut (projets en attente depuis longtemps).
- Pièces jointes dans les notes.
- Éditeur mis en forme pour la description du projet et les notes du client (texte brut pour l'instant).
