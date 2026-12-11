<?php
/**
 * Plugin Name:       GetMoxel
 * Plugin URI:        https://www.getmoxel.com/docs
 * Description:       Privacy-first analytics that shows where people leave your forms and checkout, and what to change. No cookies. Paste your site key and you are done.
 * Version:           0.1.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Moxel
 * Author URI:        https://www.getmoxel.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       getmoxel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MOXEL_VERSION', '0.1.0' );
define( 'MOXEL_OPTION', 'moxel_settings' );
define( 'MOXEL_SCRIPT_URL', 'https://www.getmoxel.com/m.js' );

/**
 * The saved settings, with defaults filled in.
 *
 * @return array{site_key: string, depth: string, skip_admins: bool}
 */
function moxel_settings() {
	$saved = get_option( MOXEL_OPTION, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	return array(
		'site_key'    => isset( $saved['site_key'] ) ? (string) $saved['site_key'] : '',
		'depth'       => isset( $saved['depth'] ) ? (string) $saved['depth'] : 'vibey',
		'skip_admins' => isset( $saved['skip_admins'] ) ? (bool) $saved['skip_admins'] : true,
	);
}

/**
 * The three depths, each with the sentence a site owner reads to pick one.
 *
 * @return array<string, array{label: string, says: string}>
 */
function moxel_depths() {
	return array(
		'chill' => array(
			'label' => 'Chill',
			'says'  => __( 'Page visits and where people came from. The lightest option.', 'getmoxel' ),
		),
		'vibey' => array(
			'label' => 'Vibey',
			'says'  => __( 'Adds clicks, scroll depth and which forms people start and finish. Most sites want this.', 'getmoxel' ),
		),
		'feral' => array(
			'label' => 'Feral',
			'says'  => __( 'Adds the exact form field people leave on, field errors and rage clicks. Best for checkout and signup pages.', 'getmoxel' ),
		),
	);
}

/** A public site key looks like mx_pub_ followed by letters and digits. */
function moxel_clean_key( $value ) {
	$value = strtolower( trim( (string) $value ) );
	return preg_match( '/^mx_pub_[a-z0-9]{8,64}$/', $value ) ? $value : '';
}

// ---- The tag on the front end ------------------------------------------

/** True when this page view should carry the tracker. */
function moxel_should_track() {
	$s = moxel_settings();
	if ( '' === $s['site_key'] ) {
		return false;
	}
	if ( is_admin() || is_customize_preview() || wp_doing_ajax() ) {
		return false;
	}
	if ( $s['skip_admins'] && current_user_can( 'edit_posts' ) ) {
		return false;
	}
	/**
	 * Filters whether Moxel loads on this page.
	 *
	 * @param bool $track True to load the tracker.
	 */
	return (bool) apply_filters( 'moxel_should_track', true );
}

add_action( 'wp_enqueue_scripts', 'moxel_enqueue' );
function moxel_enqueue() {
	if ( ! moxel_should_track() ) {
		return;
	}
	/** Filters the tracker URL, for people who serve it from their own domain. */
	$src = apply_filters( 'moxel_script_url', MOXEL_SCRIPT_URL );
	// No version query: m.js is served with its own cache rules.
	wp_enqueue_script(
		'moxel',
		$src,
		array(),
		null,
		array(
			'strategy'  => 'defer',
			'in_footer' => false,
		)
	);
}

add_filter( 'script_loader_tag', 'moxel_tag_attributes', 10, 2 );
function moxel_tag_attributes( $tag, $handle ) {
	if ( 'moxel' !== $handle ) {
		return $tag;
	}
	$s     = moxel_settings();
	$depth = array_key_exists( $s['depth'], moxel_depths() ) ? $s['depth'] : 'vibey';
	$attrs = sprintf( ' data-site="%s" data-depth="%s"', esc_attr( $s['site_key'] ), esc_attr( $depth ) );
	/** Filters the ingest endpoint. Empty means the script's own origin. */
	$endpoint = (string) apply_filters( 'moxel_endpoint', '' );
	if ( '' !== $endpoint ) {
		$attrs .= sprintf( ' data-endpoint="%s"', esc_url( $endpoint ) );
	}
	// Optimisation plugins that bundle scripts would break the data attributes.
	$attrs .= ' data-no-optimize="1" data-cfasync="false"';
	return preg_replace( '/<script\b/', '<script' . $attrs, $tag, 1 );
}

// ---- Settings ----------------------------------------------------------

add_action( 'admin_init', 'moxel_register_settings' );
function moxel_register_settings() {
	register_setting(
		'moxel',
		MOXEL_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'moxel_sanitize',
			'default'           => array(),
		)
	);
}

function moxel_sanitize( $input ) {
	$input = is_array( $input ) ? $input : array();
	$raw   = isset( $input['site_key'] ) ? trim( (string) $input['site_key'] ) : '';
	$key   = moxel_clean_key( $raw );
	if ( '' !== $raw && '' === $key ) {
		add_settings_error(
			MOXEL_OPTION,
			'moxel_bad_key',
			__( 'That does not look like a Moxel site key. It starts with mx_pub_ and you can copy it from your Moxel dashboard.', 'getmoxel' )
		);
		$key = moxel_settings()['site_key'];
	}
	$depth = isset( $input['depth'] ) ? (string) $input['depth'] : 'vibey';
	return array(
		'site_key'    => $key,
		'depth'       => array_key_exists( $depth, moxel_depths() ) ? $depth : 'vibey',
		'skip_admins' => ! empty( $input['skip_admins'] ),
	);
}

add_action( 'admin_menu', 'moxel_menu' );
function moxel_menu() {
	add_options_page( 'Moxel', 'Moxel', 'manage_options', 'moxel', 'moxel_settings_page' );
}

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'moxel_action_links' );
function moxel_action_links( $links ) {
	$url = admin_url( 'options-general.php?page=moxel' );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'getmoxel' ) . '</a>' );
	return $links;
}

add_action( 'admin_notices', 'moxel_missing_key_notice' );
function moxel_missing_key_notice() {
	if ( ! current_user_can( 'manage_options' ) || '' !== moxel_settings()['site_key'] ) {
		return;
	}
	$screen = get_current_screen();
	if ( $screen && 'settings_page_moxel' === $screen->id ) {
		return;
	}
	printf(
		'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
		esc_html__( 'Moxel is installed but not counting anything yet. It needs your site key.', 'getmoxel' ),
		esc_url( admin_url( 'options-general.php?page=moxel' ) ),
		esc_html__( 'Add it now', 'getmoxel' )
	);
}

function moxel_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$s      = moxel_settings();
	$depths = moxel_depths();
	$name   = MOXEL_OPTION;
	?>
	<div class="wrap">
		<h1>Moxel</h1>
		<p style="max-width:640px">
			<?php esc_html_e( 'Moxel shows where visitors leave your pages, forms and checkout, and tells you what to change. It sets no cookies and never reads what anyone types.', 'getmoxel' ); ?>
		</p>

		<form method="post" action="options.php">
			<?php settings_fields( 'moxel' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="moxel-site-key"><?php esc_html_e( 'Site key', 'getmoxel' ); ?></label></th>
					<td>
						<input type="text" id="moxel-site-key" class="regular-text code" name="<?php echo esc_attr( $name ); ?>[site_key]" value="<?php echo esc_attr( $s['site_key'] ); ?>" placeholder="mx_pub_..." autocomplete="off" spellcheck="false" />
						<p class="description">
							<?php
							printf(
								/* translators: %s: link to the Moxel dashboard */
								esc_html__( 'Copy it from your %s. No account yet? Signing up takes a minute.', 'getmoxel' ),
								'<a href="https://www.getmoxel.com/dashboard" target="_blank" rel="noopener">' . esc_html__( 'Moxel dashboard', 'getmoxel' ) . '</a>'
							);
							?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'How much to watch', 'getmoxel' ); ?></th>
					<td>
						<fieldset>
							<?php foreach ( $depths as $value => $depth ) : ?>
								<label style="display:block;margin-bottom:8px">
									<input type="radio" name="<?php echo esc_attr( $name ); ?>[depth]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $s['depth'], $value ); ?> />
									<strong><?php echo esc_html( $depth['label'] ); ?></strong>. <?php echo esc_html( $depth['says'] ); ?>
								</label>
							<?php endforeach; ?>
						</fieldset>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Your own visits', 'getmoxel' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[skip_admins]" value="1" <?php checked( $s['skip_admins'] ); ?> />
							<?php esc_html_e( 'Do not count me or anyone else who can edit this site while logged in', 'getmoxel' ); ?>
						</label>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Save', 'getmoxel' ) ); ?>
		</form>

		<?php if ( '' !== $s['site_key'] ) : ?>
			<p style="max-width:640px">
				<?php
				if ( $s['skip_admins'] ) {
					esc_html_e( 'Moxel is on. To check it, open your site in a private window, then look at your Moxel dashboard. The visit shows up within a few seconds.', 'getmoxel' );
				} else {
					esc_html_e( 'Moxel is on. Open your site once, then look at your Moxel dashboard. The visit shows up within a few seconds.', 'getmoxel' );
				}
				?>
			</p>
		<?php endif; ?>
	</div>
	<?php
}
