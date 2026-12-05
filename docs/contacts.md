# Contacts

[← Sommaire](README.md) · voir aussi [Clients](clients.md)

Les personnes avec qui l'équipe échange chez un client : nom, fonction, email, numéros de
téléphone, et si elles sont toujours en poste.

## Fonctionnel

### Informations d'un contact

| Information | Obligatoire | Règles |
|---|---|---|
| Prénom | Non | 100 caractères max. |
| Nom | Oui | 100 caractères max. |
| Fonction | Non | 150 caractères max. (« Directrice des achats »). |
| Email | Non | Adresse validée. |
| Statut | Oui | **En poste** (par défaut) ou **A quitté l'entreprise**. |
| Téléphones | Non | Autant que nécessaire. Chacun a un type (**Mobile**, **Fixe / ligne directe**, **Standard**, **Autre**) et un numéro : chiffres, espaces, points, tirets, parenthèses et un « + » initial, 30 caractères max. |

Un contact appartient à un seul client. Une personne qui change d'entreprise devient un nouveau
contact chez son nouvel employeur ; l'ancien est marqué « A quitté l'entreprise ».

### Parcours

- **Fiche client** (`/clients/{id}`, section « Contacts ») : les contacts en poste d'abord, puis
  ceux qui sont partis (grisés, avec un badge), chacun trié par nom. Email et numéros sont
  cliquables (`mailto:`, `tel:`).
- **Ajouter un contact** : bouton de la section, page dédiée. Une ligne de téléphone est prête ;
  « Ajouter un numéro » en ajoute d'autres, la croix en retire une. Une ligne laissée sans numéro
  est ignorée.
- **Modifier** (icône crayon) : toutes les informations, y compris le statut.
- **Supprimer** (icône corbeille) : après confirmation, le contact et ses numéros sont supprimés
  définitivement.

### Contact principal

Un client peut avoir **un** contact principal : la personne à joindre en premier. Il est facultatif.

- On le choisit avec l'étoile d'un contact sur la fiche client (un clic), ou avec la case
  « Contact principal » du formulaire. En choisir un autre remplace le précédent ; recliquer sur
  l'étoile du contact principal le retire.
- Il apparaît en tête des contacts avec un badge « Contact principal », et dans la colonne
  « Contact principal » de la liste des clients.
- Seule une personne en poste peut l'être. Passer le contact principal à « A quitté
  l'entreprise » le retire automatiquement ; le supprimer aussi.

### Contacts des projets

Un contact peut suivre un ou plusieurs [projets](projects.md) de son client. Le supprimer le retire
de ces projets ; s'il quitte l'entreprise, il reste sur ses projets mais n'en est plus le contact
principal.

### Statut plutôt que suppression

Quand une personne quitte l'entreprise, on change son statut au lieu de la supprimer : elle reste
visible sur la fiche, et l'historique du client reste compréhensible. La suppression sert aux
erreurs de saisie et aux doublons.

### Droits

Tout utilisateur connecté ajoute, modifie et supprime des contacts, y compris sur un client
archivé. La suppression n'est pas réservée aux administrateurs : l'historique du client en garde la
trace (nom du contact, auteur, date).

### Historique

Les changements apparaissent dans l'historique du client (voir [Clients](clients.md#historique)) :

| Événement | Détail affiché |
|---|---|
| Contact ajouté | Nom du contact |
| Contact modifié | Nom du contact et champs touchés : nom, fonction, email, téléphones |
| Statut d'un contact modifié | Jeanne Martin : En poste → A quitté l'entreprise |
| Contact supprimé | Nom du contact au moment de la suppression |
| Contact principal modifié | Nouveau contact principal, « ancien → nouveau », ou « X n'est plus contact principal » |

Chaque changement de contact met aussi à jour la date et l'auteur de la dernière modification du
client.

## Technique

### Modèle de données

**`App\Entity\Contact`** (table `contact`)

| Colonne | Type | Notes |
|---|---|---|
| `client_id` | FK `client` | `ON DELETE CASCADE` : les contacts partent avec leur client |
| `first_name` | varchar(100), null | |
| `last_name` | varchar(100) | |
| `job_title` | varchar(150), null | |
| `email` | varchar(180), null | |
| `status` | varchar(20) | Enum `ContactStatus` : `active`, `left` |

`Contact::getFullName()` donne « Prénom Nom » (ou le nom seul). `Client::getContacts()` est la
relation inverse, triée par statut (`active` avant `left`), nom, prénom ;
`Client::getSortedContacts()` y place en plus le contact principal en tête (ordre de la fiche).

**Contact principal** : colonne `client.primary_contact_id` (FK `contact`, `ON DELETE SET NULL`),
`Client::$primaryContact`. Un seul par client par construction. `Client::setPrimaryContact()`
refuse un contact d'un autre client ou parti (`InvalidArgumentException`), et
`Contact::setStatus(Left)` retire le rôle s'il l'avait, sur le client comme sur ses projets
(`Contact::$projects`, côté inverse de `Project::$contacts`). Migration : `src/Migrations/Version20261126214038.php`.

**`App\Entity\ContactPhone`** (table `contact_phone`)

| Colonne | Type | Notes |
|---|---|---|
| `contact_id` | FK `contact` | `ON DELETE CASCADE` |
| `type` | varchar(20) | Enum `PhoneType` : `mobile`, `direct`, `switchboard`, `other` |
| `number` | varchar(30) | Contrainte `App\Validator\PhoneNumber`, partagée avec le téléphone du client |

Un numéro n'existe que par son contact : `Contact::$phones` est en `cascade: ['persist', 'remove']`
et `orphanRemoval`, donc retirer un numéro de la collection le supprime.

Migration : `src/Migrations/Version20261126212219.php`.

### Historique

`App\Doctrine\ClientAuditListener` (voir [Clients](clients.md#audit--appdoctrineclientauditlistener))
traite aussi les contacts dans le même `onFlush` :

- un `Contact` inséré → `contact_added` ; supprimé → `contact_removed` ;
- un `Contact` modifié → `contact_status_changed` si `status` change, et `contact_updated` pour
  `firstName`/`lastName` (« name »), `jobTitle`, `email` ;
- un `ContactPhone` inséré, modifié ou supprimé → champ `phones` de `contact_updated`, sauf si
  son contact est lui-même créé ou supprimé dans le même flush ;
- tous les champs d'un même contact sont regroupés en un seul `contact_updated`, dans l'ordre du
  formulaire ;
- le client du contact reçoit `markUpdated()`, sauf s'il est créé ou supprimé dans le même flush ;
- le changement de `Client::$primaryContact` donne `primary_contact_changed`, avec
  `{"from": nom|null, "to": nom|null}`. Le contrôleur retire explicitement le rôle avant de
  supprimer le contact principal, pour que l'historique le dise (la FK `SET NULL` seule ne passe
  pas par Doctrine).

Contenu de `details` : `{"contact": "Jeanne Martin"}`, plus `fields` (`contact_updated`) ou
`from`/`to` (valeurs de `ContactStatus`, `contact_status_changed`). Le nom est copié : il reste
lisible après la suppression du contact.

### Routes : `App\Controller\ContactController`

| Route | Méthode | URL | Rôle |
|---|---|---|---|
| `contact_new` | GET, POST | `/clients/{clientId}/contacts/nouveau` | Ajout |
| `contact_edit` | GET, POST | `/clients/{clientId}/contacts/{id}/modifier` | Modification |
| `contact_toggle_primary` | POST | `/clients/{clientId}/contacts/{id}/principal` | Définit ou retire le contact principal (jeton CSRF `contact-primary-{id}`) |
| `contact_delete` | POST | `/clients/{clientId}/contacts/{id}/supprimer` | Suppression (jeton CSRF `contact-delete-{id}`) |

Un contact est chargé avec son client (`#[MapEntity(expr: 'repository.findOneBy({"id": id, "client": clientId})')]`) :
l'identifiant d'un contact sous un autre client donne une 404. Après chaque action, retour à la
fiche client, ancre `#contacts`.

### Formulaire et numéros multiples

- `src/Form/ContactType.php` : champ `phones` en `CollectionType` (`allow_add`, `allow_delete`,
  `by_reference: false`), avec `delete_empty` qui ignore les lignes sans numéro.
- `src/Form/ContactPhoneType.php` : type et numéro d'une ligne.
- Case `primary` non mappée de `ContactType` (option `primary` pour sa valeur initiale) ; une
  contrainte `Callback` la refuse pour un contact parti, et `ContactController::applyPrimary()`
  l'applique au client.
- Le contrôleur ajoute une ligne vide quand le contact n'a pas de numéro : on peut saisir le premier
  sans JavaScript.
- `assets/controllers/form_collection_controller.js` (Stimulus, réutilisable pour toute
  `CollectionType`) : ajoute une ligne à partir du prototype (`__name__` remplacé par un index
  croissant) et donne le focus à son premier champ texte ; retire une ligne et rend le focus au
  bouton d'ajout.
- `templates/contact/_phone_row.html.twig` : une ligne, utilisée pour les lignes existantes et
  comme prototype.

### Templates

| Fichier | Rôle |
|---|---|
| `templates/client/_contacts.html.twig` | Section « Contacts » de la fiche client, fenêtres de suppression |
| `templates/contact/form.html.twig` | Ajout et modification |
| `templates/contact/_phone_row.html.twig` | Ligne de téléphone (et prototype) |

### Tests

| Test | Couvre |
|---|---|
| `tests/Controller/ContactControllerTest.php` | Ajout avec plusieurs numéros (lignes vides ignorées), erreurs, départ et retrait d'un numéro, ordre d'affichage, contact principal (étoile, case, départ, suppression), suppression, contact d'un autre client (404), CSRF |
| `tests/Doctrine/ClientAuditListenerTest.php` | Événements de contact et de contact principal dans l'historique, mise à jour du client, cascade à la suppression du client |
| `tests/Entity/ClientTest.php` | Règles du contact principal (même client, en poste, retiré au départ) |
| `tests/a11y/run.mjs` | Fiche avec contacts, fenêtre de suppression, formulaire avec deux numéros, erreurs |

### Évolutions possibles

- Annuaire global des contacts (tous clients), avec recherche.
- Rattacher une personne qui change d'entreprise à son ancien contact.
