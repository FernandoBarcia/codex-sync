<?php
/**
 * Plugin Name: Codex Sync
 * Description: Sincronización de lectura con CrossPoint.
 * Version: 0.2.10
 * Requires PHP: 7.4
 */
defined('ABSPATH') || exit;
if (!defined('CODEX_KOSYNC_LAB')) define('CODEX_KOSYNC_LAB',true);
require_once __DIR__.'/wordpress.php';
require_once __DIR__.'/library.php';
require_once __DIR__.'/log.php';
require_once __DIR__.'/admin.php';
register_deactivation_hook(__FILE__,function(){delete_option('codex_kosync_lab_account');});
