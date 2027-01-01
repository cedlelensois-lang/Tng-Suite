# Éventail / roue de parenté

Roue d’ascendants, de descendants ou mixte, interactive (zoom, déplacement, export PDF ou PNG). La page comporte deux sections : **Générer une roue** (aperçu + shortcode à copier) et **Réglages** (valeurs par défaut).

## Dans l’administration

Menu **TNG Suite > Arbres & visualisations**, sections **Éventail : générer une roue** et **Éventail : réglages**.

![Éventail / roue de parenté](../images/fan.png)

## Réglages du module

| Réglage | Effet |
|---|---|
| Personne de départ par défaut | Identifiant TNG utilisé quand `person` n’est pas indiqué. |
| Type / Générations | Ascendants, descendants ou mixte ; nombre de générations (ascendants jusqu’à 12, descendants jusqu’au plafond réglé). |
| Forme / Hauteur | Cercle complet, trois quarts ou demi-cercle ; hauteur en pixels. |
| Coloration / Style / Palette | Par génération, par branche ou par sexe ; teinte légère ou plein ; palette (Arc-en-ciel, Classique, Pastel, Vive, Daltonien, Camaïeu de bleus, Terre, Gris, et 10 palettes généalogiques : Sépia, Héritage, Automne, Coucher de soleil, Côte, Printemps, Camaïeux de verts / rouges / violets, Bleu et rose — cette dernière est faite pour la coloration « par sexe » : les deux premières couleurs servent aux hommes et aux femmes ; les camaïeux se prêtent bien à « par génération ») ou palette personnalisée. |
| Contenu : dates, lieux, prénoms, style des textes, conjoints, zoom, ancêtres inconnus | Années / dates complètes / aucune ; lieux (aucun, commune, complet) ; premier prénom ou tous ; symboles (° †) ou lettres (N : D : M :) ; affichage des conjoints ; texte qui s’enrichit au zoom ; cases vides pour les ancêtres inconnus. |
| Qui peut voir le graphique | Tout le monde, utilisateurs connectés ou administrateurs. |
| Cache (minutes) | Durée de mise en cache des données de la roue (30 par défaut). |

## Shortcodes

```
[tng_fan person="I1" asc="6"]
```

Roue d’ascendants sur 6 générations.

```
[tng_fan person="I1" mode="mixed" asc="4" desc="3" shape="half"]
```

Roue mixte en demi-cercle.

```
[tng_roue person="I1"]
```

Alias français de `[tng_fan]`.

### Attributs

| Attribut | Valeurs | Défaut | Rôle |
|---|---|---|---|
| person | I1 | réglage | Personne de départ (obligatoire si aucune valeur par défaut). |
| tree | identifiant d’arbre | Général | Arbre (gedcom). |
| mode | ancestors, descendants, mixed | réglage | Type de roue. |
| asc / desc | 1–12 / 1–plafond | réglage | Générations d’ascendants / de descendants. |
| shape | full, three, half | réglage | Cercle complet, trois quarts, demi-cercle. |
| color | generation, branch, sex | réglage | Mode de coloration. |
| style | tint, solid | réglage | Teinte légère ou couleur pleine. |
| palette | id de palette ou `custom` | réglage | Palette de couleurs. |
| colors | `#aabbcc,#112233…` | (vide) | Couleurs imposées (jusqu’à 12), prioritaires sur la palette. |
| dates | years, full, none | réglage | Format des dates. |
| places | none, commune, full | réglage | Lieux affichés. |
| spouses | 1 / 0 | réglage | Afficher les conjoints. |
| living | default, hide, show | default | `hide` masque les vivants ; `show` les affiche seulement si Général l’autorise. |
| zoomdetail | 1 / 0 | réglage | Texte enrichi au zoom. |
| nicknames | 1 / 0 | réglage | Affiche le surnom TNG entre parenthèses juste après le nom de famille (« MALVACHE (Titi) Jean ») ; ignoré s’il n’est qu’un des prénoms. Aussi dans le panneau (case « Surnoms ») et dans l’export PDF/PNG. |
| labels | symbols, letters | réglage | Symboles (° †) ou lettres. |
| pdf | 1 / 0 | 1 | Bouton d’export (PDF ou PNG). |
| controls | 1 / 0 | 1 | Barre du haut (types de roue, retour, export, options) et panneau d’options ; `0` = roue seule, avec zoom. |
| tabs | 1 / 0 | 1 | `0` masque seulement les trois boutons Roue d’ascendance / descendance / mixte (le reste de la barre reste affiché). |
| height | pixels | réglage | Hauteur de la roue. |
| class | classe CSS | (vide) | Classe CSS ajoutée au conteneur. |

## Utilisation

1. Section « Générer une roue » : choisissez la personne, le type, les générations, les couleurs et le contenu, puis cliquez sur **Générer la roue**.
2. Vérifiez l’aperçu, puis copiez le shortcode affiché sous le bouton.
3. Collez-le dans une page. Les valeurs par défaut se règlent dans la section Réglages.

## Remarques

- Export : le bouton **Exporter en PDF ou en PNG** ouvre une boîte de dialogue avec le **format de sortie** (PDF vectoriel ou PNG), le format de la feuille (adapté au texte, **taille maximale**, automatique, A4 à A0), l’orientation et le contenu (**complet** par défaut : dates et lieux complets ; ou selon les réglages du graphique). Le texte de chaque case est réduit pour tenir, jusqu’à 0,4 pt : dans les générations extérieures, très étroites, il est complet mais minuscule, à lire en zoomant dans le **PDF** (vectoriel, zoom sans limite). La boîte indique combien de cases ont un texte lisible (4 pt ou plus). Un PNG, limité en pixels, ne peut pas montrer ce détail : préférez le PDF pour une grande roue. Le **PNG** est une image : résolution au choix (150, 200 — recommandé — ou 300 dpi) et fond blanc ou **transparent** (case à cocher). Si la taille demandée dépasse la limite d’image du navigateur, la résolution est réduite automatiquement et le message l’indique. Le PNG est généré dans le navigateur : rien n’est envoyé au serveur.
- `living="show"` n’a aucun effet si « Toujours masquer » est choisi dans **Général**.
- Si l’accès est limité (connectés / administrateurs), les autres visiteurs voient un message à la place du graphique.
- Les résultats sont mis en cache ; après une modification dans TNG, utilisez **Général > Maintenance > Vider les caches** pour les voir tout de suite.

## Autres affichages : Constellation, arbre interactif, carte des migrations

Les trois partagent l’accès, la confidentialité (vivants / privés), le cache et la connexion du module. Leur palette par défaut est **Bleu et rose** (réglable par `palette` ou `colors`).

### Modèle « Constellation » (`[tng_fan model="constellation"]`)

L’éventail peut s’afficher en **arbre radial** : la personne au centre, ses ancêtres en branches courbes, chaque branche recevant un secteur proportionnel au nombre d’ancêtres connus qu’elle porte. Les boutons **Éventail / Constellation** de la barre (ou la liste « Modèle » du panneau) permettent de passer de l’un à l’autre. Dans ce modèle, seule l’ascendance est tracée (pas de descendance ni de conjoints) et l’export PDF/PNG n’est pas proposé.

| Attribut | Valeurs | Défaut | Rôle |
|---|---|---|---|
| model | fan, constellation | fan | Modèle d’affichage au départ. |
| ccolor | side, grandparent, sex, generation | side | Lignées : côté paternel / maternel (bleu / rose par défaut), les quatre grands-parents, le sexe, ou la génération. |
| cpalette | identifiant de palette | bluepink | Palette propre à la constellation (mêmes palettes que l’éventail). |

- Les liens **en pointillés** signalent un lien parent-enfant marqué dans TNG (colonnes « relation » du père ou de la mère : adopté, probable, etc. ; seul le vide, « naissance » ou « naturel » compte comme un lien normal).
- Les noms apparaissent au zoom, là où la place le permet.

### Arbre interactif (`[tng_explorer person="I1"]`, alias `[arbre_interactif]`)

La personne centrale est au milieu, ses parents au-dessus, ses enfants au-dessous. Une pastille **« +N »** indique le nombre d’ancêtres (au-dessus) ou de descendants (au-dessous) cachés derrière une personne : un clic **déroule la branche** (les données sont chargées à la demande), un second clic la replie (**« − »**). Sur chaque carte, **◎** recentre l’arbre sur la personne et **↗** ouvre sa fiche TNG ; la zone de recherche et le bouton « Retour » permettent de repartir ailleurs. L’année de mariage est affichée entre les deux parents ; la couleur de la carte suit le sexe.

| Attribut | Valeurs | Défaut | Rôle |
|---|---|---|---|
| person | identifiant TNG | réglage du module | Personne de départ. |
| open | 0 à 3 | 1 | Niveaux d’ancêtres ouverts d’emblée. |
| palette / colors | palette ou couleurs | bluepink | Couleurs (homme, femme). |
| dates | years, full | years | Années ou dates complètes. |
| nicknames | 1 / 0 | 1 | Affiche le surnom TNG. |
| search | 1 / 0 | 1 | Zone de recherche. |
| living, tree, height, class | | | Comme pour l’éventail. |

Les descendants d’une personne vivante masquée ne sont pas dévoilés (pas de pastille).

### Carte des migrations (`[tng_migrations person="I1"]`, alias `[carte_migrations]`)

Une carte (Leaflet, même fond de carte que la Heatmap) : on **cherche une personne** et on voit le parcours de ses ancêtres (naissance ou baptême, mariages, décès ou sépulture), avec en option son **conjoint** et ses **enfants** (cases à cocher). Les lieux sont des **cercles** (le nombre de personnes est écrit dedans ; les lieux proches se regroupent : « Oran et 2 autres »), les déplacements des **flèches courbes colorées par branche** (bleu paternel, rose maternel avec la palette par défaut). La carte a les boutons −, +, « Vue entière » et une légende. Sous la carte, la liste des **branches** (« D’où vient la famille ») : un clic suit une branche, un clic sur un cercle montre qui y a vécu.

| Attribut | Valeurs | Défaut | Rôle |
|---|---|---|---|
| person | identifiant TNG | réglage du module | Personne de départ. |
| asc | 1 à 12 | 6 | Générations d’ascendance suivies. |
| lines | 1 à 3 | 2 | Branches : 1 = 2 (père, mère), 2 = 4 (grands-parents), 3 = 8. |
| spouses / children | 0 ou 1 | 0 | Cases « Conjoint » / « Enfants » cochées au départ. |
| search | 0 ou 1 | 1 | Champ de recherche d’une autre personne. |
| palette / colors | palette ou couleurs | bluepink | Couleurs des branches. |
| provider | esri_gray, osm, osm_fr, opentopo, esri_street, esri_topo, esri_imagery, esri_ocean | réglage de la Heatmap | Fond de carte. |
| living, tree, height, class | | | Comme pour l’éventail. |

- Seuls les lieux ayant des **coordonnées** dans la table des lieux de TNG sont tracés ; le panneau indique combien de lieux n’en ont pas, et les administrateurs en voient la liste (à géocoder dans TNG).
- Les personnes vivantes ou privées masquées ne sont pas tracées.

### Carte d’événements d’une personne (`[tng_events_map person="I1"]`, alias `[carte_evenements]`)

La carte d’**une seule personne** : chaque événement a une **icône** (★ naissance, goutte baptême, cœur mariage, maison résidence, croix décès, stèle sépulture, silhouette naissance d’un enfant) et les lieux sont reliés, dans l’ordre du temps, par un **parcours** fléché (du bleu au rose avec la palette par défaut). À côté, la liste chronologique des événements : un clic centre la carte sur le lieu. Des boutons-filtres par type, une case « Parcours » et un bouton « Lecture » (déroulé pas à pas) complètent l’affichage.

| Attribut | Valeurs | Défaut | Rôle |
|---|---|---|---|
| person | identifiant TNG | réglage du module | Personne affichée. |
| children | 0 ou 1 | 0 | Ajoute les naissances des enfants. |
| lines | 0 ou 1 | 1 | Trace le parcours entre les lieux. |
| search | 0 ou 1 | 1 | Champ de recherche d’une autre personne. |
| provider, living, tree, height, class | | | Comme pour la carte des migrations. |

- Événements lus : naissance, baptême, mariages (avec le nom du conjoint), décès, sépulture ; tous les **autres événements de TNG** (résidence, profession, service militaire, divorce, recensement, émigration, etc.) qui ont **une date et un lieu**, pour la personne et ses familles ; les événements sans date ou sans lieu sont ignorés. Chaque type a son bouton-filtre. La **cause** de l’événement (décès, etc.) et ses **notes** (sauf les notes secrètes de TNG) s’affichent dans la liste ; les notes sont raccourcies à 500 caractères. Seuls les lieux ayant des coordonnées sont placés ; les autres restent dans la liste (« non placé »).
- Une personne vivante ou privée masquée n’est pas affichée.

---
[← Guide des modules](README.md)
