<?php
/**
 * Plugin Name: BeyondWords: Async generation
 * Description: Runs audio generation through cron, as on WordPress VIP, and only when a test fires it.
 * Author:      BeyondWords
 * License:     GPL-2.0-or-later
 */

add_filter( 'beyondwords_async_generate_audio', '__return_true' );

// Page loads would otherwise spawn cron and race the test's "still queued" assertions.
if ( ! defined( 'DISABLE_WP_CRON' ) ) {
	define( 'DISABLE_WP_CRON', true );
}
