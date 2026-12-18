<?php
/**
 * Plugin Name: Reti Riserve Copia Traduzioni
 * Description: Con Polylang gratuito, la nuova traduzione creata dal pulsante "+" parte con titolo, contenuto ed estratto del contenuto originale, da tradurre.
 * Version: 1.1.0
 * Author: area051.com
 * Author URI: https://area051.com
 * Update URI: https://github.com/studioblq/rete-riserve-export-import-drupal
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Text Domain: rete-riserve-copia-traduzioni
 */

defined('ABSPATH') || exit;

require_once __DIR__ . '/lib/class-area051-github-updater.php';
new Area051_GitHub_Updater_V3(__FILE__, 'rete-riserve-copia-traduzioni');

if (!class_exists('Rdr_Copia_Traduzioni')) {

    class Rdr_Copia_Traduzioni {
        const MENU_SLUG = 'rete-riserve-copia-traduzioni';
        const PARENT_MENU_SLUG = 'reti-riserve-suite';
        // Nonce action of Polylang's "+" link (src/admin/admin-links.php, Polylang 3.9).
        const POLYLANG_NONCE = 'new-post-translation';

        /** @var WP_Post|null|false Source post for this request: null = not checked yet, false = none. */
        protected $source = null;

        /** @var string Name of the source language, for the editor notice. */
        protected $source_language = '';

        /** @var bool Whether something was copied in this request. */
        protected $copied = false;

        public function init() {
            add_action('admin_menu', array($this, 'register_admin_menu'), 20);

            // Core applies these only to new posts (get_default_post_to_edit), classic and block editor.
            add_filter('default_title', array($this, 'filter_title'), 20, 2);
            add_filter('default_content', array($this, 'filter_content'), 20, 2);
            add_filter('default_excerpt', array($this, 'filter_excerpt'), 20, 2);

            add_action('enqueue_block_editor_assets', array($this, 'enqueue_block_editor_notice'));
            add_action('admin_notices', array($this, 'print_classic_editor_notice'));
        }

        /* -------------------------------------------------------------- */
        /* Copy                                                           */
        /* -------------------------------------------------------------- */

        public function filter_title($title, $post = null) {
            $source = $this->get_source($post);
            return $source ? $this->mark_copied($source->post_title) : $title;
        }

        public function filter_content($content, $post = null) {
            $source = $this->get_source($post);
            if (!$source) {
                return $content;
            }
            $this->prepare_divi_translation($source, $post);
            // Raw post_content: blocks stay exactly as they are.
            return $this->mark_copied($source->post_content);
        }

        /**
         * Divi: in the block editor it replaces the content of a "clean new post" (an untouched
         * auto-draft) with its placeholder and asks whether to use the builder; either answer
         * leaves the page empty. The translation is saved right away as a real draft with the
         * copied title, content and excerpt, as Divi itself does for its new pages, so the
         * editor opens it as an existing page. A Divi original also passes on its Divi settings.
         *
         * @param WP_Post      $source   Original post.
         * @param WP_Post|null $new_post New auto-draft.
         */
        protected function prepare_divi_translation($source, $new_post) {
            if (!($new_post instanceof WP_Post) || $new_post->ID <= 0 || $new_post->post_status !== 'auto-draft') {
                return;
            }
            if (!function_exists('et_builder_enabled_for_post_type') || !et_builder_enabled_for_post_type($new_post->post_type)) {
                return;
            }
            /**
             * Whether to save the new translation as a draft at once (Divi only).
             *
             * @param bool    $save
             * @param WP_Post $source
             */
            if (!apply_filters('rdr_copia_traduzioni_save_draft', true, $source)) {
                return;
            }

            global $wpdb;
            $wpdb->update(
                $wpdb->posts,
                array(
                    'post_title' => (string) $source->post_title,
                    'post_content' => (string) $source->post_content,
                    'post_excerpt' => (string) $source->post_excerpt,
                    'post_status' => 'draft',
                ),
                array('ID' => (int) $new_post->ID, 'post_status' => 'auto-draft')
            );
            clean_post_cache((int) $new_post->ID);

            $content = (string) $source->post_content;
            $is_divi = get_post_meta($source->ID, '_et_pb_use_builder', true) === 'on'
                || strpos($content, '[et_pb_section') !== false
                || strpos($content, '<!-- wp:divi/') !== false;
            if (!$is_divi) {
                return;
            }

            foreach (get_post_meta($source->ID) as $key => $values) {
                $is_divi_setting = (strpos($key, '_et_pb_') === 0 && strpos($key, '_et_pb_ab_') !== 0)
                    || in_array($key, array('_et_builder_version', '_et_gb_content_width'), true);
                if (!$is_divi_setting || !isset($values[0]) || metadata_exists('post', $new_post->ID, $key)) {
                    continue;
                }
                add_post_meta($new_post->ID, $key, maybe_unserialize($values[0]), true);
            }

            /**
             * Fires after a Divi translation has been prepared.
             *
             * @param int $new_post_id New auto-draft ID.
             * @param int $source_id   Original post ID.
             */
            do_action('rdr_copia_traduzioni_divi_prepared', (int) $new_post->ID, (int) $source->ID);
        }

        public function filter_excerpt($excerpt, $post = null) {
            $source = $this->get_source($post);
            return $source ? $this->mark_copied($source->post_excerpt) : $excerpt;
        }

        protected function mark_copied($value) {
            if ((string) $value !== '') {
                $this->copied = true;
            }
            return $value;
        }

        /**
         * The post to copy from, only when every check passes; otherwise null, silently.
         *
         * @param WP_Post|null $new_post The new (auto-draft) post being created.
         * @return WP_Post|null
         */
        protected function get_source($new_post) {
            if ($this->source === null) {
                $this->source = $this->find_source($new_post);
            }
            return $this->source ?: null;
        }

        protected function find_source($new_post) {
            global $pagenow;

            if (!is_admin() || $pagenow !== 'post-new.php') {
                return false;
            }
            // Polylang Pro already duplicates contents.
            if (defined('POLYLANG_PRO') || !function_exists('pll_get_post_language') || !function_exists('pll_languages_list')) {
                return false;
            }
            if (!isset($_GET['from_post'], $_GET['new_lang'], $_GET['_wpnonce'])) {
                return false;
            }
            if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), self::POLYLANG_NONCE)) {
                return false;
            }

            $from_raw = wp_unslash($_GET['from_post']);
            if (!is_scalar($from_raw) || !ctype_digit((string) $from_raw) || (int) $from_raw <= 0) {
                return false;
            }
            $source = get_post((int) $from_raw);
            if (!($source instanceof WP_Post) || $source->post_status === 'auto-draft' || $source->post_status === 'trash') {
                return false;
            }
            if (!current_user_can('edit_post', $source->ID)) {
                return false;
            }

            $new_type = ($new_post instanceof WP_Post) ? $new_post->post_type : '';
            if ($new_type === '' && isset($_GET['post_type'])) {
                $new_type = sanitize_key(wp_unslash($_GET['post_type']));
            }
            if ($new_type === '') {
                $new_type = 'post';
            }
            if ($source->post_type !== $new_type || !in_array($new_type, $this->get_post_types(), true)) {
                return false;
            }

            $new_lang = sanitize_key(wp_unslash($_GET['new_lang']));
            $languages = (array) pll_languages_list(array('fields' => 'slug'));
            $source_lang = (string) pll_get_post_language($source->ID, 'slug');
            if ($new_lang === '' || !in_array($new_lang, $languages, true) || $source_lang === '' || $source_lang === $new_lang) {
                return false;
            }

            $this->source_language = (string) pll_get_post_language($source->ID, 'name');
            return $source;
        }

        /** post and page, plus the custom post types Polylang translates. */
        public function get_post_types() {
            $types = array('post', 'page');
            if (function_exists('pll_is_translated_post_type')) {
                foreach (get_post_types(array('show_ui' => true), 'names') as $type) {
                    if (!in_array($type, $types, true) && $type !== 'attachment' && pll_is_translated_post_type($type)) {
                        $types[] = $type;
                    }
                }
            }
            /**
             * Post types whose new translations start from the original text.
             *
             * @param string[] $types
             */
            $types = apply_filters('rdr_copia_traduzioni_post_types', $types);
            return array_values(array_filter(array_map('sanitize_key', (array) $types)));
        }

        /* -------------------------------------------------------------- */
        /* Editor notice                                                  */
        /* -------------------------------------------------------------- */

        protected function notice_text() {
            return sprintf(
                /* translators: %s: language of the original content, e.g. Italiano */
                __('Testo copiato dalla versione %s: traducilo prima di pubblicare.', 'rete-riserve-copia-traduzioni'),
                $this->source_language
            );
        }

        public function enqueue_block_editor_notice() {
            if (!$this->copied) {
                return;
            }
            wp_register_script('rdr-copia-traduzioni-notice', false, array('wp-data', 'wp-notices', 'wp-dom-ready'), '1.0.0', true);
            wp_enqueue_script('rdr-copia-traduzioni-notice');
            wp_add_inline_script(
                'rdr-copia-traduzioni-notice',
                'wp.domReady(function(){wp.data.dispatch("core/notices").createNotice("warning",' . wp_json_encode($this->notice_text()) . ',{id:"rdr-copia-traduzioni",isDismissible:true});});'
            );
        }

        public function print_classic_editor_notice() {
            if (!$this->copied || (function_exists('get_current_screen') && get_current_screen() && get_current_screen()->is_block_editor())) {
                return;
            }
            echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html($this->notice_text()) . '</p></div>';
        }

        /* -------------------------------------------------------------- */
        /* Info page (no settings)                                        */
        /* -------------------------------------------------------------- */

        public function register_admin_menu() {
            if (!isset($GLOBALS['admin_page_hooks'][self::PARENT_MENU_SLUG])) {
                add_menu_page(
                    __('Area051 WP', 'rete-riserve-copia-traduzioni'),
                    __('Area051 WP', 'rete-riserve-copia-traduzioni'),
                    'manage_options',
                    self::PARENT_MENU_SLUG,
                    array($this, 'render_admin_page'),
                    'dashicons-admin-tools',
                    58
                );
            }

            add_submenu_page(
                self::PARENT_MENU_SLUG,
                __('Copia Traduzioni', 'rete-riserve-copia-traduzioni'),
                __('Copia Traduzioni', 'rete-riserve-copia-traduzioni'),
                'manage_options',
                self::MENU_SLUG,
                array($this, 'render_admin_page')
            );
        }

        public function render_admin_page() {
            if (!current_user_can('manage_options')) {
                return;
            }

            $polylang = function_exists('pll_get_post_language');
            $pro = defined('POLYLANG_PRO');

            echo '<div class="wrap">';
            echo '<h1>' . esc_html__('Copia Traduzioni', 'rete-riserve-copia-traduzioni') . '</h1>';
            echo '<p style="max-width:900px;">' . esc_html__('Quando crei una traduzione con il pulsante "+" di Polylang, la nuova versione parte con titolo, contenuto (blocchi compresi) ed estratto dell\'originale: traduci sopra il testo invece di ripartire da zero. L\'originale non viene modificato. Non ci sono impostazioni.', 'rete-riserve-copia-traduzioni') . '</p>';

            echo '<table class="widefat striped" style="max-width:900px;"><tbody>';
            $status = $pro
                ? array('warning', __('Polylang Pro attivo: usa la sua duplicazione, questo plugin non fa nulla.', 'rete-riserve-copia-traduzioni'))
                : ($polylang
                    ? array('yes', __('Polylang attivo: la copia è in funzione.', 'rete-riserve-copia-traduzioni'))
                    : array('no', __('Polylang non attivo: il plugin non fa nulla.', 'rete-riserve-copia-traduzioni')));
            echo '<tr><th style="width:220px;">' . esc_html__('Stato', 'rete-riserve-copia-traduzioni') . '</th><td><span class="dashicons dashicons-' . esc_attr($status[0]) . '"></span> ' . esc_html($status[1]) . '</td></tr>';
            if ($polylang) {
                $names = array();
                foreach ($this->get_post_types() as $type) {
                    $object = get_post_type_object($type);
                    $names[] = $object ? $object->labels->name . ' (' . $type . ')' : $type;
                }
                echo '<tr><th>' . esc_html__('Contenuti gestiti', 'rete-riserve-copia-traduzioni') . '</th><td>' . esc_html(implode(', ', $names)) . '</td></tr>';
                echo '<tr><th>' . esc_html__('Lingue', 'rete-riserve-copia-traduzioni') . '</th><td>' . esc_html(implode(', ', (array) pll_languages_list(array('fields' => 'name')))) . '</td></tr>';
            }
            echo '</tbody></table>';

            echo '<h2>' . esc_html__('Come si usa', 'rete-riserve-copia-traduzioni') . '</h2>';
            echo '<ol style="max-width:900px;">';
            echo '<li>' . esc_html__('Apri l\'elenco articoli o pagine, oppure il riquadro Lingue nell\'editor, e clicca "+" sulla lingua da creare.', 'rete-riserve-copia-traduzioni') . '</li>';
            echo '<li>' . esc_html__('La nuova versione si apre con il testo originale e un avviso giallo: traduci blocco per blocco.', 'rete-riserve-copia-traduzioni') . '</li>';
            echo '<li>' . esc_html__('Controlla categoria e immagine in evidenza (le copia Polylang se la sincronizzazione è attiva), poi pubblica.', 'rete-riserve-copia-traduzioni') . '</li>';
            echo '</ol>';
            echo '<p style="max-width:900px;color:#50575e;">' . esc_html__('Copia solo se hai il permesso di modificare l\'originale, se il tipo di contenuto è lo stesso e se la lingua nuova è diversa da quella originale. I contenuti già esistenti e quelli creati normalmente non vengono toccati.', 'rete-riserve-copia-traduzioni') . '</p>';
            echo '</div>';
        }
    }

    add_action('plugins_loaded', function () {
        $plugin = new Rdr_Copia_Traduzioni();
        $plugin->init();
    });
}
