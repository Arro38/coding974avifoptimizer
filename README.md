# Coding974 AVIF & Imagick Optimizer

Module PrestaShop **8.1+ / 9** qui **booste la génération des images produits** en
remplaçant **GD par Imagick** et en activant la production d'images **AVIF** et **WebP**
nouvelle génération.

> Par [Coding974](https://coding974.com).

> ⚠️ **Compatibilité : PrestaShop 8.1.0 minimum.** Le format **AVIF** et la signature de
> `ImageManager::resize()` utilisée ici n'existent qu'à partir de la 8.1. Sur 1.7 et 8.0,
> l'override provoquerait une erreur fatale — l'installation est donc volontairement
> bloquée sous 8.1 (garde-fou dans `install()`).

## Pourquoi

- **AVIF / WebP** : des images jusqu'à **-50 % de poids** vs JPEG à qualité égale →
  pages plus rapides, meilleur SEO, moins de bande passante.
- **Imagick > GD** : meilleure qualité de redimensionnement (filtre Lanczos) et
  gestion correcte de l'orientation EXIF.
- **Génération plus rapide** grâce à deux optimisations embarquées :
  1. **Cache de la source décodée** — à l'upload, PrestaShop redimensionne la même
     photo ~10 fois (5 formats JPEG + 5 AVIF). On décode l'image **une seule fois**
     (~20 ms de clone au lieu de ~450 ms de re-décodage par format).
  2. **Pré-réduction rapide** — sur les grandes photos de shooting (>3× la cible),
     une réduction par échantillonnage précède le Lanczos → ~10× plus rapide, qualité
     finale identique.
- **Repli GD automatique** : si Imagick est absent, le module reste sûr et utilise GD.

## Prérequis

- **PrestaShop 8.1.0 ou supérieur** (AVIF natif).
- PHP avec l'**extension Imagick** activée, idéalement compilée avec le **support AVIF**
  (ImageMagick ≥ 7.0.25 + libheif/libaom). Sans AVIF dans Imagick, les autres formats
  (JPEG/PNG/WebP) fonctionnent quand même.
- Les réglages de qualité PrestaShop sont respectés :
  `PS_JPEG_QUALITY`, `PS_PNG_QUALITY`, `PS_WEBP_QUALITY`, `PS_AVIF_QUALITY`,
  `PS_IMAGE_QUALITY`, `PS_IMAGE_GENERATION_METHOD`.

## Installation

**Méthode recommandée — depuis la release :**
téléchargez le ZIP de la [dernière release](../../releases/latest) puis, dans le
back-office : **Modules → Module Manager → Téléverser un module** → sélectionnez le ZIP.

Ensuite (pour les deux méthodes) :

1. ⚠️ **Un seul override par méthode.** Si la boutique possède déjà un override manuel
   `override/classes/ImageManager.php`, **supprimez-le AVANT** d'installer le module
   (sinon l'installation échoue ou refuse de copier l'override).
2. Installez **« Coding974 AVIF & Imagick Optimizer »** depuis le Module Manager.
   PrestaShop copie automatiquement l'override dans `override/classes/` et régénère
   l'index des classes. (L'installation est refusée si la version < 8.1.0.)
3. **Régénérez les miniatures** : BO → Préférences → Images → *Régénérer les miniatures*,
   pour produire les nouveaux formats sur le catalogue existant.

*(Installation manuelle : copiez le dossier `coding974avifoptimizer/` dans `modules/`
puis installez-le via le BO.)*

## Désinstallation

Désinstaller le module via le BO retire l'override et fait revenir PrestaShop à GD.
Pensez à vider le cache si besoin.

## Notes techniques

- L'override étend `ImageManagerCore` et surcharge `resize()`, `create()`, `thumbnail()`
  ainsi que les listes `MIME_TYPE_SUPPORTED` / `EXTENSIONS_SUPPORTED` (ajout d'AVIF/WebP/SVG).
- Le cache de source est **statique** : il ne vit que le temps de la requête PHP, aucune
  empreinte mémoire persistante.
- Tout est encapsulé dans des `try/catch` avec repli GD et journalisation via `error_log`.

## Compatibilité

PrestaShop **8.1.x, 9.x**. Mono ou multi-boutique. (1.7 / 8.0 non supportés : pas d'AVIF.)

## Licence

Distribué sous licence **MIT** — libre d'utilisation, de modification et de
redistribution. Voir le fichier [LICENSE](LICENSE).

## Auteur

Développé et offert à la communauté par **[Coding974](https://coding974.com)**.
