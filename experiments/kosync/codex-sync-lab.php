<?php
/**
 * Plugin Name: Codex Sync Native Lab
 * Description: Experimental CrossPoint native synchronization. Disposable test sites only.
 * Version: 0.1.0
 * Requires PHP: 7.4
 */
defined('ABSPATH') || exit;
if (!defined('CODEX_KOSYNC_LAB') || CODEX_KOSYNC_LAB !== true) {
    add_action('admin_notices',function(){
        if(current_user_can('manage_options')) echo '<div class="notice notice-warning"><p>Codex Sync Native Lab is disabled. Use only on a disposable test site.</p></div>';
    });
    return;
}
require_once __DIR__.'/wordpress.php';
require_once __DIR__.'/library.php';
require_once __DIR__.'/admin.php';
register_deactivation_hook(__FILE__,function(){delete_option('codex_kosync_lab_account');});
