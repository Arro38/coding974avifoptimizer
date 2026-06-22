<?php
/**
 * Coding974 AVIF & Imagick Optimizer
 *
 * Booste la generation d'images de PrestaShop : remplace GD par Imagick et
 * active la production d'images AVIF/WebP nouvelle generation (jusqu'a -50% de
 * poids vs JPEG, a qualite egale). Embarque deux optimisations cles :
 *   - cache de la source decodee (1 seul decodage pour les ~10 formats generes)
 *   - pre-reduction rapide des grandes photos avant le filtre Lanczos
 * Repli automatique sur GD si Imagick n'est pas disponible.
 *
 * @author    Coding974 <https://coding974.com>
 * @copyright Coding974
 * @license   MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class Coding974avifoptimizer extends Module
{
    public function __construct()
    {
        $this->name = 'coding974avifoptimizer';
        $this->tab = 'administration';
        $this->version = '1.0.0';
        $this->author = 'Coding974';
        $this->need_instance = 0;
        // AVIF + signature resize() compatible : PrestaShop 8.1.0+ uniquement.
        $this->ps_versions_compliancy = ['min' => '8.1.0', 'max' => _PS_VERSION_];
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Coding974 AVIF & Imagick Optimizer');
        $this->description = $this->l(
            'Genere vos images produits en AVIF / WebP avec Imagick au lieu de GD : '
            . 'images plus legeres (jusqu\'a -50% vs JPEG), meilleure qualite et '
            . 'generation nettement plus rapide (cache de la source decodee + '
            . 'pre-reduction des grandes photos). Repli GD automatique si Imagick absent. '
            . 'Par Coding974 (coding974.com).'
        );
        $this->confirmUninstall = $this->l(
            'Confirmer ? L\'override ImageManager sera retire et PrestaShop reviendra a GD.'
        );

        if (!extension_loaded('imagick')) {
            $this->warning = $this->l(
                'L\'extension PHP Imagick n\'est pas chargee : le module s\'installera '
                . 'mais utilisera GD en repli (pas d\'AVIF, aucun gain). Installez/activez '
                . 'Imagick (avec le support AVIF) pour profiter du module.'
            );
        }
    }

    /**
     * A l'installation, PrestaShop copie automatiquement override/classes/ImageManager.php
     * dans le override/ global et l'enregistre. On regenere ensuite l'index des classes
     * pour que l'override soit pris en compte immediatement.
     */
    public function install()
    {
        // Garde-fou : AVIF natif et la signature de ImageManager::resize() n'existent
        // qu'a partir de PrestaShop 8.1.0. Sur 1.7 / 8.0, l'override casserait.
        if (version_compare(_PS_VERSION_, '8.1.0', '<')) {
            $this->_errors[] = $this->l(
                'Ce module requiert PrestaShop 8.1.0 ou superieur (AVIF natif). '
                . 'Version detectee : ' . _PS_VERSION_ . '.'
            );

            return false;
        }

        if (!parent::install()) {
            return false;
        }

        $this->regenerateClassIndex();

        return true;
    }

    /**
     * A la desinstallation, PrestaShop retire l'override. On regenere l'index pour
     * revenir proprement a l'implementation native (GD).
     */
    public function uninstall()
    {
        if (!parent::uninstall()) {
            return false;
        }

        $this->regenerateClassIndex();

        return true;
    }

    /**
     * Regenere cache/class_index.php (PrestaShopAutoload) pour prendre/retirer l'override
     * sans avoir a vider le cache manuellement. Best-effort : ne bloque jamais.
     */
    protected function regenerateClassIndex()
    {
        try {
            if (class_exists('PrestaShopAutoload')) {
                PrestaShopAutoload::getInstance()->generateIndex();
            }
        } catch (Exception $e) {
            // best-effort : un vidage de cache manuel via le BO suffira
        }
    }
}
