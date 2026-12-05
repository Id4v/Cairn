# Cairn : charte de design

Règles à suivre pour toute interface de Cairn (templates Twig, composants, CSS, textes).
Les valeurs concrètes (couleurs, police, arrondis) sont définies **une seule fois** dans le
`@theme` de [`assets/styles/app.css`](../assets/styles/app.css). Ce document dit comment s'en servir.

## 1. Produit et ambiance

- **Ce que c'est** : un outil interne métier, utilisé au quotidien par une petite équipe connue.
  On optimise pour l'usage répété, pas pour séduire un visiteur.
- **Ambiance** : chaleureuse et humaine, minérale. Un cairn est un empilement de pierres qui balise
  un sentier : l'interface guide, rassure, ne crie pas.
- **Personnalité** : chaleureux, posé, clair, fiable.
- **À ne jamais évoquer** : le tableau de bord « corporate » froid, le néon, le gadget.
- **Densité** : équilibrée. Espacements confortables par défaut, mais tableaux et listes compacts
  dès qu'il y a de la donnée à parcourir.

### Style graphique : flat chaleureux

Cairn suit un **flat design chaleureux**. La chaleur vient de la palette (ocre, neutres sable), de la
police arrondie et du ton des textes, **pas** d'effets visuels.

- **Aplats** : chaque surface a une couleur unie (`bg-canvas`, `bg-surface`, `bg-tint`). Pas de
  dégradés, de textures, de transparences décoratives, de flou ni de verre dépoli.
- **Structure par les traits** : on sépare et on groupe avec des bordures fines (`border-line`,
  1px) et l'espacement, pas avec des ombres ni des fonds empilés.
- **Profondeur minimale** : tout est au même niveau, sauf ce qui flotte réellement au-dessus du
  contenu (menu déroulant, modale, toast), seul cas où une ombre (`shadow-md`) est permise.
- **Couleur parcimonieuse** : l'ocre signale l'action et l'état actif ; les teintes douces
  (`bg-tint`, `bg-*-soft`) servent aux états et badges ; tout le reste est en neutres sable.
- **Icônes** : uniquement le jeu **[Lucide](https://lucide.dev/icons/)** (au trait, épaisseur 2),
  via Symfony UX Icons : `{{ ux_icon('lucide:sun', {class: 'size-4', 'aria-hidden': 'true'}) }}`.
  Taille 16 à 20px (`size-4` / `size-5`), couleur héritée du texte. Pas de SVG d'icône écrit à la
  main, pas d'icônes pleines ni d'emoji. En dev, une nouvelle icône est téléchargée et enregistrée
  dans `assets/icons/lucide/` au premier affichage : commiter ce fichier avec le template. Icône
  décorative : `aria-hidden`; bouton-icône seul : `aria-label` sur le bouton.
- **Illustrations** : rares, en aplats limités à la palette (comme le logo en courbes de niveau).
  Pas de photos d'ambiance ni d'illustrations 3D.
- **Mouvement** : transitions courtes (150 à 200ms) sur la couleur ou l'opacité au survol et au
  focus. Pas d'animations décoratives, de rebonds ni de parallaxe.

Styles explicitement écartés : néobrutalisme (contours épais, ombres décalées), Material à
élévations multiples, glassmorphisme, neumorphisme, skeuomorphisme.

## 2. Couleurs

Toujours utiliser les **tokens sémantiques**, jamais une couleur Tailwind brute (`bg-amber-600`,
`text-gray-500`…) ni un hex dans un template. Les tokens s'adaptent seuls au thème sombre.

| Token (utilitaire) | Rôle |
|---|---|
| `bg-canvas` | Fond de page |
| `bg-surface` | Cartes, panneaux, barre d'en-tête |
| `bg-field` | Fond des champs de formulaire |
| `bg-tint` | Fond teinté ocre : élément de navigation actif, badge neutre, sélection |
| `text-ink` | Texte principal |
| `text-ink-muted` | Texte secondaire, aides, métadonnées |
| `border-line` | Bordures décoratives : séparateurs, contours de cartes |
| `border-line-strong` | Contours des champs de formulaire (contraste 3:1 requis) |
| `bg-primary` / `hover:bg-primary-hover` + `text-on-primary` | Action principale |
| `text-primary-ink` | Texte ou icône couleur ocre sur fond clair (liens, élément actif) |
| `text-accent` | Accent secondaire vert-de-gris : information, éléments neutres mis en avant |
| `text-success` + `bg-success-soft` | Confirmation |
| `text-warning` + `bg-warning-soft` | Avertissement |
| `text-danger` + `bg-danger-soft` | Erreur, action destructrice |
| `bg-scrim` | Voile qui assombrit la page derrière une modale ou le menu mobile (sombre dans les deux thèmes) |

Règles :

- **Ocre = action.** `bg-primary` est réservé au bouton principal et à quelques éléments actifs. Pas de
  grands aplats ocre décoratifs.
- **Un seul bouton primaire par vue** (ou par formulaire). Les autres sont secondaires ou discrets.
- Le texte sur fond teinté utilise la couleur foncée de la même famille (`text-primary-ink` sur
  `bg-tint`, `text-danger` sur `bg-danger-soft`), jamais du gris ou du noir.
- L'avertissement (orange brûlé) et la couleur principale (ocre) sont proches : un avertissement est
  **toujours** accompagné d'une icône et d'un texte explicite.
- Ne jamais transmettre une information par la couleur seule (statut = badge avec texte).

### Thème sombre

Par défaut, le thème suit le réglage du système. L'utilisateur peut forcer clair ou sombre avec le
sélecteur de thème (`templates/_theme_switcher.html.twig`, présent dans l'en-tête et sur la page de
connexion) ; son choix est mémorisé dans le navigateur (`localStorage`, clé `cairn-theme`) et
appliqué avant le premier affichage par un script en tête de `base.html.twig`.

Techniquement, chaque token est un `light-dark(<clair>, <sombre>)` et `<html data-theme="light|dark">`
fixe le `color-scheme`. Pas de variante `dark:` dans les templates pour les couleurs : les tokens
basculent déjà. N'utiliser `dark:` (qui suit le même choix) que pour un cas réellement spécifique
(une image, une illustration).

## 3. Typographie

- **Police unique** : Nunito (variable, auto-hébergée via `@fontsource-variable/nunito`), classe
  `font-sans`. Pas de deuxième police, pas de chargement depuis un CDN.
- **Graisses** : 400 (texte), 600 (labels, titres, boutons), 700 (titre de page uniquement).
- **Échelle** :

| Usage | Classes |
|---|---|
| Titre de page | `text-2xl font-bold` |
| Titre de section / carte | `text-lg font-semibold` |
| Texte courant | `text-base` |
| Tableaux, listes denses, labels | `text-sm` |
| Aides, métadonnées, badges | `text-xs` / `text-sm text-ink-muted` |

- Casse de phrase partout (« Ajouter un utilisateur », pas « Ajouter Un Utilisateur »). Pas de
  texte tout en majuscules.

## 4. Formes, bordures, élévation

- **Arrondis discrets** : `rounded-control` (4px) pour boutons, champs, badges ;
  `rounded-card` (6px) pour cartes, panneaux, modales.
- **Bordures plutôt qu'ombres** : une carte = `bg-surface border border-line rounded-card`.
  Ombre uniquement pour ce qui flotte au-dessus du contenu (menu déroulant, modale, toast) :
  `shadow-md`. Voir « Style graphique : flat chaleureux » (section 1).
- Bordures de 1px. Une épaisseur supérieure est réservée au focus et au liseré d'un élément actif.
- Pas de dégradés, pas de flou, pas de pilules.

## 5. Espacement et mise en page

- Échelle Tailwind par défaut (multiples de 4px). Valeurs usuelles : `gap-2`/`gap-3` dans un
  composant, `gap-6` entre blocs, `p-4`/`p-5` dans une carte, `py-8` pour le contenu de page.
- Contenu principal : largeur max `max-w-6xl mx-auto px-4 sm:px-6`.
- Formulaires courts (connexion, modale) : une colonne, largeur max `max-w-md`, label au-dessus du
  champ.
- Formulaires longs (plusieurs sections, ex. modifier un client) : une carte par section, sur toute
  la largeur du contenu. À partir de `lg`, les sections se répartissent sur deux colonnes
  (`grid items-start gap-6 lg:grid-cols-2`, chaque colonne empile ses cartes) ; en dessous, une seule
  colonne. Dans une carte (`@container`), des champs courts et liés partagent une ligne seulement si
  la carte est assez large (`@md:grid-cols-…`, ex. code postal + ville) : on raisonne sur la largeur
  de la carte, pas de l'écran. Boutons en bas à droite, sous la grille.
- Responsive : l'outil doit rester utilisable sur mobile (≥ 375px), mais le bureau est la cible
  principale.

### Layouts

Deux niveaux de gabarit, à réutiliser plutôt que recopier :

- **`base.html.twig`** : la coquille HTML commune (langue, viewport, favicon, thème, assets Vite,
  fond et police). Bloc `body` libre. Ne pas l'étendre directement : passer par l'un des deux
  layouts ci-dessous.
- **`layouts/auth.html.twig`** : pages publiques hors application (connexion, invitation, pages
  d'erreur) : logo, titre, carte centrée et sélecteur de thème. Blocs `page_title` (obligatoire),
  `page_intro`, `card`, `footer`.
- **`layouts/app.html.twig`** : toutes les pages de l'application connectée. Il ajoute le lien
  d'évitement « Aller au contenu », le **menu latéral** (logo, navigation, sélecteur de thème,
  compte et déconnexion), les messages flash et la ligne de titre. Il n'y a pas d'en-tête horizontal. Une page définit :
  - `page_title` (obligatoire) : affiché en `<h1>` et repris dans `<title>` (« Accueil · Cairn ») ;
  - `page_actions` (optionnel) : boutons alignés à droite du titre, un seul primaire ;
  - `content` : le contenu de la page ;
  - `page_header` : à surcharger seulement pour remplacer toute la ligne de titre.

```twig
{% extends 'layouts/app.html.twig' %}

{% block page_title %}Balises{% endblock %}

{% block page_actions %}
    <a href="{{ path('app_marker_new') }}" class="…bouton primaire…">Ajouter</a>
{% endblock %}

{% block content %}…{% endblock %}
```

Partials associés :

- `_theme_switcher.html.twig` : sélecteur système / clair / sombre (contrôleur Stimulus `theme`).
- `layouts/_sidebar.html.twig` : le menu latéral. La navigation est la liste `nav_items` en tête
  du fichier ; ajouter une entrée `{route, label, icon}` (icône Lucide obligatoire) par nouvelle
  section, avec `role` pour la restreindre et `section` (préfixe de routes) pour la garder active sur
  les sous-pages. L'entrée active reçoit `aria-current="page"` et le style `bg-tint text-primary-ink`.
  - Déplié (240px) : icônes et libellés ; replié (64px) : icônes seules, libellés lus par les
    lecteurs d'écran, info-bulle au survol. Le logo seul reste visible, sans le nom « Cairn ».
  - Bureau (≥ 768px) : déplié par défaut, l'état replié est mémorisé (`localStorage`, clé
    `cairn-sidebar`) et appliqué avant le premier affichage. Mobile : toujours replié ; le bouton
    l'ouvre par-dessus le contenu (fond assombri, fermeture par Échap, clic à côté ou navigation).
  - Dans un template, la variante Tailwind `expanded:` cible l'état déplié (ex. `hidden expanded:inline`).
- `layouts/_flash_messages.html.twig` : affiche les messages de `addFlash()` avec les types
  `success`, `warning`, `danger` (alias `error`) et `info` ; un type inconnu est rendu comme `info`.

## 6. Composants

Recettes de base. Quand un motif se répète, en faire un composant Twig plutôt que recopier les classes.

**Bouton primaire**
`inline-flex h-9 items-center gap-2 rounded-control bg-primary px-4 text-sm font-semibold text-on-primary hover:bg-primary-hover`

**Bouton secondaire**
`inline-flex h-9 items-center gap-2 rounded-control border border-line-strong bg-surface px-4 text-sm font-semibold text-ink hover:bg-tint`

**Bouton destructif** : comme le secondaire avec `text-danger`, et une confirmation avant l'action.

**Champ de formulaire**
`block h-9 w-full rounded-control border border-line-strong bg-field px-3 text-ink placeholder:text-ink-muted`
- Label : `text-sm font-semibold`, toujours visible (pas de placeholder en guise de label).
- Erreur : bordure `border-danger` + message `text-sm text-danger` sous le champ.

**Formulaires Symfony** : le thème `templates/form/cairn_theme.html.twig` (enregistré globalement)
applique ces recettes à `form_row()` / `form_widget()` : label, champ, zone de texte, liste déroulante, aide, erreurs (avec
`aria-invalid` et `aria-describedby`), case à cocher. Écrire les boutons dans le template, pas avec
`SubmitType`.

**Champ à suggestions** (Symfony UX Autocomplete / Tom Select, ex. les tags d'un projet) : option
`autocomplete: true` sur un `ChoiceType`. Les règles `.ts-*` de `assets/styles/app.css` lui donnent
l'allure d'un champ (contour `line-strong`, fond `field`, focus ocre) ; les valeurs choisies sont
des badges `bg-tint text-primary-ink` avec une croix. Entrée valide, Tab passe au champ suivant.
Voir [Projets](projects.md#champ-de-tags-symfony-ux-autocomplete) pour les correctifs
d'accessibilité (`tag_field_controller.js`).

**Focus** (tous les éléments interactifs)
`focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary`.
Ne jamais supprimer le focus visible.

**Carte** : `rounded-card border border-line bg-surface p-5`.

**Fenêtre modale** (`templates/_dialog.html.twig`, élément `<dialog>` natif)
- À utiliser pour les formulaires courts (1 à 3 champs, ex. inviter un utilisateur) et les
  confirmations (ex. suppression). Un formulaire long ou une consultation gardent une page dédiée.
- Ouverture et fermeture sans JavaScript, par les commandes natives :
  `<button type="button" commandfor="id-du-dialog" command="show-modal">` et `command="close"`.
  Échap et un clic à côté ferment la fenêtre (`closedby="any"`).
- Confirmation : passer `described_by` (id du paragraphe qui décrit la conséquence) pour que les
  lecteurs d'écran l'annoncent à l'ouverture.
- Contenu : titre (`h2`) et bouton Fermer en en-tête ; boutons en bas à droite, « Annuler » (discret,
  `command="close"`) puis l'action (un seul bouton primaire, ou destructif pour une suppression).
- Formulaire : poster vers sa propre route ; en cas d'erreur, réafficher la page avec
  `open: true` pour rouvrir la fenêtre avec les messages. Mettre `autofocus` sur le premier champ.
- Seul élément avec une ombre (`shadow-md`) et un fond assombri derrière (`backdrop:bg-scrim`).

**Message flash** : `flex items-center gap-3 rounded-control bg-success-soft px-4 py-3 text-sm text-success`
(ou `warning` / `danger`), avec une icône en tête.

**Badge de statut** : `rounded-control px-2 py-0.5 text-xs font-semibold` + couple
`text-x` / `bg-x-soft` (ou `text-primary-ink bg-tint` pour un statut neutre).

**Tableau** : en-têtes `text-xs font-semibold text-ink-muted`, lignes séparées par `border-line`,
`text-sm`, hauteur de ligne compacte (`py-2`). Pas de cartes arrondies pour chaque ligne.

**État vide** : une phrase qui invite à agir + l'action principale. Le vocabulaire du sentier est
bienvenu avec parcimonie (« Aucune balise pour l'instant. Crée la première pour commencer. »).

**Logo** : courbes de niveau autour d'un sommet (relief, sentier, cible : garder le cap). Deux courbes
au trait en `accent`, sommet plein en `primary`. Source : `assets/img/cairn.svg`.
Favicon : `public/favicon.svg` (mêmes formes et couleurs, bascule clair/sombre).
Partial `templates/_logo.html.twig` : `{{ include('_logo.html.twig', {size: 28}) }}`.

## 7. Textes de l'interface

- **Langue** : français. **Tutoiement** partout.
- Ton direct, convivial et précis ; pas familier pour autant.
- Boutons : verbe à l'infinitif, 1 à 3 mots (« Ajouter », « Enregistrer », « Se connecter »).
  Jamais « OK », « Valider » seul si un verbe plus précis existe.
- Erreurs : ce qui s'est passé, puis quoi faire. « Identifiants invalides. Vérifie ton email et ton
  mot de passe. » Pas de « Erreur : », pas de message technique brut.
- Confirmations : courtes, au passé, sans « avec succès » ni point d'exclamation
  (« Utilisateur créé. »).
- Pas de « veuillez », pas de « cliquez ici » : le lien nomme sa destination.
- Textes traduisibles via Symfony Translation dès que l'interface grossit (domaine `messages`).

## 8. Accessibilité

- Cible **WCAG 2.2 AA**. Les paires de tokens ci-dessus respectent 4.5:1 pour le texte et 3:1 pour
  les contours de champs, en clair comme en sombre. Toute nouvelle couleur doit être vérifiée.
- `<html lang="fr">`, un seul `h1` par page, titres hiérarchisés.
- Tout champ a un `<label>` associé ; tout bouton-icône a un `aria-label`.
- Navigation complète au clavier, focus visible, cibles cliquables d'au moins 24×24px.
- Respecter `prefers-reduced-motion` : animations courtes (≤ 200ms) et désactivées si demandé.

### Contrôle automatique

`composer a11y` audite les pages avec **axe-core** (WCAG 2.2 A/AA :
contrastes, libellés, rôles ARIA…) en thème clair **et** sombre, dans un vrai navigateur, avec les
assets compilés et des comptes de test. Toute violation fait échouer la commande.

L'audit est lent : il ne fait pas partie de `composer qa` et se lance explicitement, quand une
modification touche l'interface et qu'on veut la vérifier, ou avant une livraison.

- Les scénarios sont listés dans `tests/a11y/run.mjs` : **ajouter un scénario pour chaque nouvelle
  page ou état** (modale ouverte, erreur de formulaire, menu replié…).
- axe-core ne mesure pas le contraste du contour de focus ni la taille des cibles : à vérifier lors
  des revues de design (plugin d'audit UX/UI, rendu en clair et en sombre).
- Première installation sur un poste : `npx playwright install chromium --only-shell`.

## 9. À faire / à éviter

| À faire | À éviter |
|---|---|
| Tokens sémantiques (`bg-surface`, `text-ink-muted`) | Couleurs Tailwind brutes ou hex dans les templates |
| Un bouton primaire par vue | Plusieurs boutons ocre côte à côte |
| Bordures fines pour structurer | Ombres portées sur chaque carte |
| Icône + texte pour les statuts | Information portée par la couleur seule |
| Tutoiement, phrases courtes | Vouvoiement, jargon technique, « avec succès ! » |
| Coins à 4–6px | Pilules, grands arrondis |
| Aplats de couleur unie | Dégradés, textures, flou, verre dépoli |
| Icônes au trait, couleur du texte | Icônes pleines multicolores, emoji |
| Transitions de couleur courtes (≤ 200ms) | Animations décoratives, rebonds, parallaxe |
