<?php
/**
 * Uninstall cleanup for Returns.
 *
 * Runs when the plugin is deleted from wp-admin. Removes the plugin's options
 * and the submitted return requests (the returns_rma custom post type, which
 * holds customer names, emails, notes and order IDs). A return opened from a
 * right-of-withdrawal declaration (Redono Pro links it with the meta key
 * _returns_pro_withdrawal_id) is the statutory record of that withdrawal and
 * stays.
 *
 * @package Returns
 */

declare(strict_types=1);

defined('WP_UNINSTALL_PLUGIN') || exit;

/**
 * Remove this plugin's options from the current site.
 */
function returns_uninstall_site(): void
{
    delete_option('returns_settings');
    delete_option('returns_db_version');

    do {
        $ids = get_posts([
            'post_type'      => 'returns_rma',
            'post_status'    => ['any', 'trash'], // 'any' skips the trash
            'fields'         => 'ids',
            'posts_per_page' => 100,
            'no_found_rows'  => true,
            'meta_query'     => [['key' => '_returns_pro_withdrawal_id', 'compare' => 'NOT EXISTS']],
        ]);
        $gone = 0;
        foreach ($ids as $id) {
            $gone += wp_delete_post((int) $id, true) ? 1 : 0;
        }
        // Stop when nothing was deleted: another plugin may veto the deletion.
    } while ($gone > 0);
}

// Options are per site, so a network uninstall has to visit every site.
if (is_multisite()) {
    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $returns_site_id) {
        switch_to_blog((int) $returns_site_id);
        returns_uninstall_site();
        restore_current_blog();
    }
    unset($returns_site_id);
} else {
    returns_uninstall_site();
}

// The PRO banner's dismissal is stored per user, so it belongs to the
// plugin rather than to the site content. User meta is global, not
// per-site, which is why this uses delete_metadata's \$delete_all rather
// than a loop over the users of one blog.
delete_metadata('user', 0, 'returns_pro_banner_dismissed', '', true);
