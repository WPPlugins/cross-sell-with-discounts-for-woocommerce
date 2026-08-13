<?php
/**
 * Deinstallations-Routine für WooCommerce Cross-Sell.
 *
 * Läuft NUR, wenn das Plugin über „Löschen" im Admin entfernt wird (nicht beim
 * bloßen Deaktivieren). Räumt alle vom Plugin hinterlassenen DB-Daten weg:
 *   - Option  wccs_settings                          (wp_options)
 *   - Option  wccs_cache_version                     (wp_options)
 *   - Transients wccs_c*                             (wp_options)
 *   - Post-Metas _wccs_*                             (wp_postmeta)
 *   - Term-Metas wccs_*                              (wp_termmeta)
 *
 * Cart-Metas (_wccs_applied_discount / _wccs_original_price) leben nur in der
 * WooCommerce-Session und sind flüchtig — kein Aufräumen nötig. Das Plugin legt
 * keine eigenen Tabellen oder Cron-Events an.
 *
 * Die Meta-Schlüssel sind hier bewusst als Literale hinterlegt (nicht über die
 * Plugin-Konstanten), weil beim Uninstall die Plugin-Klassen nicht geladen sind.
 * Sie MÜSSEN mit den Konstanten in class-wccs-plugin.php übereinstimmen.
 */

// Nur im echten Uninstall-Kontext ausführen.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Entfernt sämtliche Plugin-Daten für den aktuellen Blog/Site.
 */
function wccs_uninstall_cleanup() {
	global $wpdb;

	// 1) Optionen (Einstellungen + Cache-Generation).
	delete_option( 'wccs_settings' );
	delete_option( 'wccs_cache_version' );

	// 1b) Zurückgebliebene Cache-Transients (wccs_c*) — die Keys tragen die
	//     Generation, sind also nicht einzeln bekannt; per LIKE aufräumen.
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_wccs\_c%' OR option_name LIKE '\_transient\_timeout\_wccs\_c%'"
	);

	// 2) Produkt-Metas — pro Schlüssel blogweit löschen.
	$post_meta_keys = array(
		'_wccs_enabled',
		'_wccs_discount',
		'_wccs_priority',
		'_wccs_short_desc',
		'_wccs_target_categories',
	);
	foreach ( $post_meta_keys as $meta_key ) {
		delete_post_meta_by_key( $meta_key );
	}

	// 3) Kategorie-Metas — es gibt kein delete_term_meta_by_key(), daher direkt
	//    über die termmeta-Tabelle. Vorbereitet gegen SQL-Injection via %s.
	$term_meta_keys = array(
		'wccs_enabled',
		'wccs_heading',
		'wccs_max_items',
	);
	foreach ( $term_meta_keys as $meta_key ) {
		$wpdb->delete( $wpdb->termmeta, array( 'meta_key' => $meta_key ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.DirectDatabaseQuery
	}
}

// Multisite-sicher: auf jedem Blog des Netzwerks aufräumen, sonst nur der aktuelle.
if ( is_multisite() ) {
	$wccs_blog_ids = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
	foreach ( $wccs_blog_ids as $blog_id ) {
		switch_to_blog( $blog_id );
		wccs_uninstall_cleanup();
		restore_current_blog();
	}
} else {
	wccs_uninstall_cleanup();
}
