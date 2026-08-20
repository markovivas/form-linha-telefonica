<?php
/**
 * Plugin Name: Formulário Linha Telefônica
 * Plugin URI: https://example.com/
 * Description: Formulário administrativo para cadastro, atualização, transferência e cancelamento de linhas telefônicas institucionais.
 * Version: 1.0.0
 * Author: Codex
 * Text Domain: formulario-linha-telefonica
 */

if (! defined('ABSPATH')) {
    exit;
}

define('FLT_PLUGIN_FILE', __FILE__);
define('FLT_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('FLT_PLUGIN_URL', plugin_dir_url(__FILE__));
define('FLT_PLUGIN_VERSION', '1.0.0');

require_once FLT_PLUGIN_DIR . 'includes/class-flt-plugin.php';

FLT_Plugin::instance();

