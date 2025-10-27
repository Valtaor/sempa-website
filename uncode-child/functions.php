<?php
/**
 * Uncode Child Theme - functions.php
 * Version SEMPA - Ordre de chargement corrigé + Hooks AJAX Réintégrés
 */

if (!defined('ABSPATH')) {
    exit; // Sécurité
}

// ===========================================
// 1. INCLUSIONS DES FICHIERS DE LOGIQUE MÉTIER
// ===========================================
$stocks_file = __DIR__ . '/includes/functions_stocks.php';
if (file_exists($stocks_file)) {
    // Ce fichier DOIT définir les fonctions:
    // inventory_get_products_ajax, inventory_add_product_ajax,
    // inventory_update_product_ajax, inventory_delete_product_ajax
    // (ou les noms équivalents pour Sempa)
    require_once $stocks_file;
} else {
    error_log("Fichier Sempa requis manquant: functions_stocks.php");
}

$commandes_file = __DIR__ . '/includes/functions_commandes.php';
if (file_exists($commandes_file)) {
    require_once $commandes_file;
}
// else { error_log("Fichier Sempa requis manquant: functions_commandes.php"); }

$db_commandes_file = __DIR__ . '/includes/db_commandes.php';
if (file_exists($db_commandes_file)) {
    require_once $db_commandes_file;
}


// ===========================================
// 2. DÉFINITION DES CLASSES PRINCIPALES
// ===========================================

// --- Classe Thème ---
final class Sempa_Theme { /* ... (Code inchangé) ... */
    public static function register() { add_action('after_setup_theme', [__CLASS__, 'load_text_domain']); add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue_styles'], 100); add_filter('uncode_activate_menu_badges', '__return_true'); }
    public static function load_text_domain() { load_child_theme_textdomain('uncode', get_stylesheet_directory() . '/languages'); }
    public static function enqueue_styles() { $v = wp_rand(); $p = 'uncode-style'; wp_enqueue_style($p, get_template_directory_uri() . '/library/css/style.css', [], $v); wp_enqueue_style('child-style', get_stylesheet_directory_uri() . '/style.css', [$p], $v); }
}

// --- Classe RankMath ---
final class Sempa_RankMath { /* ... (Code inchangé) ... */
    public static function register() { add_filter('rank_math/sitemap/portfolio/enabled', '__return_false'); add_filter('rank_math/sitemap/post_tag/enabled', '__return_false'); add_filter('rank_math/sitemap/portfolio_category/enabled', '__return_false'); add_filter('rank_math/sitemap/page_category/enabled', '__return_false'); }
}

// --- Classe Rôle Utilisateur ---
final class Sempa_Stock_Role { /* ... (Code inchangé, avec correction add_role) ... */
    const ROLE_KEY = 'gestionnaire_de_stock';
    public static function register() { add_action('init', [__CLASS__, 'ensure_role_exists']); }
    public static function ensure_role_exists() { if (get_role(self::ROLE_KEY)) return; add_role(self::ROLE_KEY, 'Gestionnaire de Stock', ['read' => true, 'manage_sempa_stock' => true]); }
}

// --- Classe Principale d'Initialisation ---
final class Sempa_App
{
    public static function boot()
    {
        Sempa_Theme::register();
        Sempa_RankMath::register();
        Sempa_Stock_Role::register();

        // Enregistrer les routes REST (si elles existent)
        if (class_exists('Sempa_Order_Route')) Sempa_Order_Route::register();
        if (class_exists('Sempa_Contact_Route')) Sempa_Contact_Route::register();
        if (class_exists('Sempa_Order_Manager')) Sempa_Order_Manager::register();

        // Enregistrer les autres composants (si définis dans les includes)
        if (class_exists('Sempa_Stock_Permissions')) Sempa_Stock_Permissions::register();
        if (class_exists('Sempa_Stock_Routes')) Sempa_Stock_Routes::register();
        if (class_exists('Sempa_Login_Redirect')) Sempa_Login_Redirect::register();
        if (class_exists('Sempa_Stocks_App')) Sempa_Stocks_App::register();
        if (class_exists('Sempa_Stocks_Login')) Sempa_Stocks_Login::register();

        // *** IMPORTANT: Enregistrer les hooks AJAX ici aussi si besoin ***
        // Ou s'assurer qu'ils sont bien enregistrés DANS les classes ci-dessus
        // via add_action('wp_ajax_...', ...) dans leurs méthodes register() ou init().
    }
}


// ===========================================
// 3. APPEL DE L'INITIALISATION (à la fin)
// ===========================================
Sempa_App::boot();
/*--------------------------------------------------------------
# AFFICHAGE "À PARTIR DE ... HT" SUR LES PRODUITS
--------------------------------------------------------------*/

/**
 * Ajoute "À partir de" avant le prix et "HT" après le prix
 * sur TOUTES les pages produits (fiches, boutique, catégories, widgets, etc.)
 *
 * Utilise le filtre woocommerce_get_price_html pour modifier directement
 * le HTML du prix au lieu de pseudo-éléments CSS (plus robuste avec Uncode).
 *
 * @param string $price_html Le HTML du prix généré par WooCommerce
 * @param WC_Product $product L'objet produit WooCommerce
 * @return string Le HTML modifié avec préfixe et suffixe
 */
add_filter('woocommerce_get_price_html', 'sempa_add_price_prefix_suffix', 10, 2);
function sempa_add_price_prefix_suffix($price_html, $product) {
    // Ne rien faire si le prix est vide ou le produit invalide
    if (empty($price_html) || !$product) {
        return $price_html;
    }

    // Ne rien faire si le prix est à 0 (produits gratuits)
    if ($product->get_price() <= 0) {
        return $price_html;
    }

    // Créer les wrappers avec classes CSS pour le styling
    $prefix = '<span class="sempa-price-prefix">À partir de </span>';
    $suffix = '<span class="sempa-price-suffix"> HT</span>';

    // Assembler : préfixe + prix original + suffixe
    return $prefix . $price_html . $suffix;
}

/**
 * Injecte les styles CSS pour le préfixe et suffixe de prix
 * Permet de personnaliser les couleurs et styles sans toucher au PHP
 */
add_action('wp_head', 'sempa_price_prefix_suffix_styles', 999);
function sempa_price_prefix_suffix_styles() {
    ?>
    <style id="sempa-price-custom-styles">
        /* Préfixe "À partir de" */
        .sempa-price-prefix {
            font-weight: 500;
            color: #333;
            margin-right: 3px;
        }

        /* Suffixe "HT" */
        .sempa-price-suffix {
            font-weight: 400;
            color: #555;
            margin-left: 2px;
        }

        /*
         * Pour personnaliser les couleurs, modifiez les valeurs color ci-dessus
         * Exemples :
         * - color: #333; (gris foncé)
         * - color: #0073aa; (bleu WordPress)
         * - color: #e74c3c; (rouge)
         */
    </style>
    <?php
}

/*--------------------------------------------------------------
# TRACKING DU CLIC SUR LE BOUTON "DEMANDER UN DEVIS"
--------------------------------------------------------------*/

/**
 * Injecte un script pour GA4
 * - Déclenche un événement "demande_devis" lorsqu’un visiteur clique sur le bouton .btn-sempa
 */
add_action('wp_footer', 'sempa_tracking_popup_devis');
function sempa_tracking_popup_devis() {
    if (is_product()) : ?>
        <script>
        document.addEventListener('DOMContentLoaded', function() {
            const devisButtons = document.querySelectorAll('.btn-sempa');
            devisButtons.forEach(btn => {
                btn.addEventListener('click', function() {
                    if (typeof gtag === 'function') {
                        gtag('event', 'demande_devis', {
                            event_category: 'CTA',
                            event_label: 'Demander un devis - Produit',
                            value: 1
                        });
                    }
                    console.log('Tracking GA4 : demande_devis envoyé');
                });
            });
        });
        </script>
    <?php
    endif;
}

/*--------------------------------------------------------------
# ZONE RÉSERVÉE FUTURES ÉVOLUTIONS
--------------------------------------------------------------*/

// Ici tu pourras ajouter :
// - Affichage dynamique des familles de produits
// - Personnalisation du formulaire pop-up
// - Intégration tracking Meta / LinkedIn

?>