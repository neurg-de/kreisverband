<?php
/**
 * Self-hosted inline SVG icon library (DSGVO-safe replacement for external FontAwesome CDN).
 *
 * All icons render inline SVG with aria-hidden="true" and currentColor inheritance,
 * eliminating external requests to cdnjs.cloudflare.com while improving LCP and accessibility.
 *
 * @package Neurg_Kreisverband
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registry of inline SVG icon paths/elements keyed by canonical name.
 *
 * Each entry defines 'viewBox' and inner SVG markup ('svg') plus optional 'fill' mode.
 *
 * @return array<string, array{viewBox: string, svg: string, mode?: string}>
 */
function gk_icon_registry() {
	static $icons = null;
	if ( null !== $icons ) {
		return $icons;
	}

	$icons = array(
		// Brand / Social icons (fill="currentColor").
		'instagram'     => array(
			'viewBox' => '0 0 24 24',
			'mode'    => 'fill',
			'svg'     => '<path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/>',
		),
		'facebook'      => array(
			'viewBox' => '0 0 24 24',
			'mode'    => 'fill',
			'svg'     => '<path d="M14 13.5h2.5l1-4H14v-2c0-1.03 0-2 2-2h1.5V2.14c-.326-.043-1.557-.14-2.857-.14C11.928 2 10 3.657 10 6.7v2.8H7v4h3V22h4v-8.5z"/>',
		),
		'x'             => array(
			'viewBox' => '0 0 24 24',
			'mode'    => 'fill',
			'svg'     => '<path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/>',
		),
		'tiktok'        => array(
			'viewBox' => '0 0 24 24',
			'mode'    => 'fill',
			'svg'     => '<path d="M19.59 6.69a4.83 4.83 0 0 1-3.77-4.25V2h-3.45v13.67a2.89 2.89 0 0 1-5.2 1.74 2.89 2.89 0 0 1 2.31-4.64 2.93 2.93 0 0 1 .88.13V9.4a6.84 6.84 0 0 0-1-.05A6.33 6.33 0 0 0 5 20.1a6.34 6.34 0 0 0 10.86-4.43v-7a8.16 8.16 0 0 0 4.77 1.52v-3.4a4.85 4.85 0 0 1-1-.1z"/>',
		),
		'threads'       => array(
			'viewBox' => '0 0 24 24',
			'mode'    => 'fill',
			'svg'     => '<path d="M12.186 24h-.007c-3.581-.024-6.334-1.205-8.184-3.509C2.35 18.44 1.5 15.586 1.472 12.01v-.017c.03-3.579.879-6.43 2.525-8.482C5.845 1.205 8.6.024 12.18 0h.014c2.746.02 5.043.725 6.826 2.098 1.677 1.29 2.858 3.13 3.509 5.467l-2.04.569c-1.104-3.96-3.898-5.984-8.304-6.015-2.91.022-5.11.936-6.54 2.717C4.307 6.504 3.616 8.914 3.589 12c.027 3.086.718 5.496 2.057 7.164 1.43 1.783 3.631 2.698 6.54 2.717 2.623-.02 4.358-.631 5.8-2.045 1.647-1.613 1.618-3.593 1.09-4.798-.31-.71-.873-1.3-1.634-1.75-.192 1.352-.622 2.446-1.284 3.272-.886 1.102-2.14 1.704-3.73 1.79-1.202.065-2.361-.218-3.259-.801-1.063-.689-1.685-1.74-1.752-2.964-.065-1.19.408-2.285 1.33-3.082.88-.76 2.119-1.207 3.583-1.291a13.853 13.853 0 0 1 3.02.142c-.126-.742-.375-1.332-.75-1.757-.513-.586-1.308-.883-2.359-.89h-.029c-.844 0-1.992.232-2.721 1.32L7.734 7.847c.98-1.454 2.568-2.256 4.478-2.256h.044c3.194.02 5.097 1.975 5.287 5.388.108.046.216.094.321.142 1.49.7 2.58 1.761 3.154 3.07.797 1.82.871 4.79-1.548 7.158-1.85 1.81-4.094 2.628-7.277 2.65zm1.003-11.69c-.242 0-.487.007-.739.021-1.836.103-2.98.946-2.916 2.143.067 1.256 1.452 1.839 2.784 1.767 1.224-.065 2.818-.543 3.086-3.71a10.5 10.5 0 0 0-2.215-.221z"/>',
		),
		'bluesky'       => array(
			'viewBox' => '0 0 24 24',
			'mode'    => 'fill',
			'svg'     => '<path d="M5.202 2.857C7.954 4.922 10.913 9.11 12 11.358c1.087-2.247 4.046-6.436 6.798-8.501C20.783 1.366 24 .213 24 3.883c0 .732-.42 6.156-.667 7.037-.856 3.061-3.978 3.842-6.755 3.37 4.854.826 6.089 3.562 3.422 6.299-5.065 5.196-7.28-1.304-7.847-2.97-.104-.305-.152-.448-.153-.327 0-.121-.05.022-.153.327-.568 1.666-2.782 8.166-7.847 2.97-2.667-2.737-1.432-5.473 3.422-6.3-2.777.473-5.899-.308-6.755-3.369C.42 10.04 0 4.615 0 3.883c0-3.67 3.217-2.517 5.202-1.026z"/>',
		),
		'mastodon'      => array(
			'viewBox' => '0 0 24 24',
			'mode'    => 'fill',
			'svg'     => '<path d="M21.327 8.566c0-4.339-2.843-5.61-2.843-5.61-1.433-.658-3.894-.935-6.451-.956h-.063c-2.557.021-5.016.298-6.45.956 0 0-2.843 1.272-2.843 5.61 0 .993-.019 2.181.012 3.441.103 4.243.778 8.425 4.701 9.463 1.809.479 3.362.579 4.612.51 2.268-.126 3.541-.809 3.541-.809l-.075-1.646s-1.621.511-3.441.449c-1.804-.062-3.707-.194-3.999-2.409a4.523 4.523 0 0 1-.04-.621s1.77.433 4.014.536c1.372.063 2.658-.08 3.965-.236 2.506-.299 4.688-1.843 4.962-3.254.434-2.223.398-5.424.398-5.424zm-3.353 5.59h-2.081V9.057c0-1.075-.452-1.62-1.357-1.62-1 0-1.501.647-1.501 1.927v2.791h-2.069V9.364c0-1.28-.501-1.927-1.502-1.927-.905 0-1.357.546-1.357 1.62v5.099H6.026V8.903c0-1.074.273-1.927.823-2.558.566-.631 1.307-.955 2.228-.955 1.065 0 1.872.409 2.405 1.228l.518.869.519-.869c.533-.819 1.34-1.228 2.405-1.228.92 0 1.662.324 2.228.955.55.631.822 1.484.822 2.558v5.253z"/>',
		),
		'youtube'       => array(
			'viewBox' => '0 0 24 24',
			'mode'    => 'fill',
			'svg'     => '<path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/>',
		),
		'whatsapp'      => array(
			'viewBox' => '0 0 24 24',
			'mode'    => 'fill',
			'svg'     => '<path d="M12.031 2c-5.516 0-9.969 4.453-9.969 9.969 0 1.766.469 3.484 1.344 5l-1.406 5.156 5.281-1.391c1.469.797 3.109 1.219 4.75 1.219 5.516 0 9.969-4.453 9.969-9.969S17.547 2 12.031 2zm5.813 14.109c-.25.703-1.453 1.344-2 1.422-.516.078-1.156.109-1.875-.125-.438-.141-1-.328-1.719-.641-3.031-1.313-5-4.375-5.156-4.578-.156-.203-1.234-1.641-1.234-3.125 0-1.484.781-2.219 1.063-2.516.281-.297.609-.375.813-.375.203 0 .406.016.578.016.188 0 .438-.078.688.516.25.609.859 2.094.938 2.25.078.156.125.344.031.547-.094.203-.141.328-.297.5-.156.172-.313.391-.453.531-.156.156-.313.313-.141.625.172.313.781 1.281 1.672 2.078 1.156 1.031 2.125 1.359 2.438 1.516.313.156.484.125.672-.078.188-.203.781-.906.984-1.219.203-.313.422-.266.703-.156.281.109 1.797.844 2.109 1 .313.156.516.234.594.359.078.125.078.734-.172 1.438z"/>',
		),
		// UI & Contact icons (stroke="currentColor").
		'rss'           => array(
			'viewBox' => '0 0 24 24',
			'svg'     => '<path d="M4 11a9 9 0 0 1 9 9"/><path d="M4 4a16 16 0 0 1 16 16"/><circle cx="5" cy="19" r="1.5" fill="currentColor" stroke="none"/>',
		),
		'envelope'      => array(
			'viewBox' => '0 0 24 24',
			'svg'     => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>',
		),
		'phone'         => array(
			'viewBox' => '0 0 24 24',
			'svg'     => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>',
		),
		'globe'         => array(
			'viewBox' => '0 0 24 24',
			'svg'     => '<circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>',
		),
		'home'          => array(
			'viewBox' => '0 0 24 24',
			'svg'     => '<path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
		),
		'location'      => array(
			'viewBox' => '0 0 24 24',
			'svg'     => '<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/>',
		),
		'landmark'      => array(
			'viewBox' => '0 0 24 24',
			'svg'     => '<line x1="3" y1="22" x2="21" y2="22"/><line x1="6" y1="18" x2="6" y2="11"/><line x1="10" y1="18" x2="10" y2="11"/><line x1="14" y1="18" x2="14" y2="11"/><line x1="18" y1="18" x2="18" y2="11"/><polygon points="12 2 20 7 4 7"/>',
		),
		'clock'         => array(
			'viewBox' => '0 0 24 24',
			'svg'     => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
		),
		'calendar'      => array(
			'viewBox' => '0 0 24 24',
			'svg'     => '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
		),
		'calendar-plus' => array(
			'viewBox' => '0 0 24 24',
			'svg'     => '<path d="M8 2v4"/><path d="M16 2v4"/><path d="M21 13V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h8"/><path d="M3 10h18"/><path d="M16 19h6"/><path d="M19 16v6"/>',
		),
		'download'      => array(
			'viewBox' => '0 0 24 24',
			'svg'     => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>',
		),
		'external-link' => array(
			'viewBox' => '0 0 24 24',
			'svg'     => '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/>',
		),
		'arrow-left'    => array(
			'viewBox' => '0 0 24 24',
			'svg'     => '<line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/>',
		),
		'arrow-right'   => array(
			'viewBox' => '0 0 24 24',
			'svg'     => '<line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/>',
		),
		'arrow-up'      => array(
			'viewBox' => '0 0 24 24',
			'svg'     => '<line x1="12" y1="19" x2="12" y2="5"/><polyline points="5 12 12 5 19 12"/>',
		),
		'chevron-right' => array(
			'viewBox' => '0 0 24 24',
			'svg'     => '<polyline points="9 18 15 12 9 6"/>',
		),
		'chevron-down'  => array(
			'viewBox' => '0 0 24 24',
			'svg'     => '<polyline points="6 9 12 15 18 9"/>',
		),
		'bars'          => array(
			'viewBox' => '0 0 24 24',
			'svg'     => '<line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>',
		),
		'times'         => array(
			'viewBox' => '0 0 24 24',
			'svg'     => '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>',
		),
		'search'        => array(
			'viewBox' => '0 0 24 24',
			'svg'     => '<circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>',
		),
		'users'         => array(
			'viewBox' => '0 0 24 24',
			'svg'     => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
		),
		'share'         => array(
			'viewBox' => '0 0 24 24',
			'svg'     => '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/>',
		),
		'copy'          => array(
			'viewBox' => '0 0 24 24',
			'svg'     => '<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
		),
		'check'         => array(
			'viewBox' => '0 0 24 24',
			'svg'     => '<polyline points="20 6 9 17 4 12"/>',
		),
		'map'           => array(
			'viewBox' => '0 0 24 24',
			'svg'     => '<polygon points="1 6 1 22 8 18 16 22 23 18 23 2 16 6 8 2 1 6"/><line x1="8" y1="2" x2="8" y2="18"/><line x1="16" y1="6" x2="16" y2="22"/>',
		),
		'list'          => array(
			'viewBox' => '0 0 24 24',
			'svg'     => '<line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/>',
		),
		'rocket'        => array(
			'viewBox' => '0 0 24 24',
			'svg'     => '<path d="M4.5 16.5c-1.5 1.26-2 5-2 5s3.74-.5 5-2c.71-.84.7-2.13-.09-2.91a2.18 2.18 0 0 0-2.91-.09z"/><path d="m12 15-3-3a22 22 0 0 1 2-3.95A12.88 12.88 0 0 1 22 2c0 2.72-.78 7.5-6 11a22.35 22.35 0 0 1-4 2z"/><path d="M9 12H4s.55-3.03 2-4c1.62-1.08 5 0 5 0"/><path d="M12 15v5s3.03-.55 4-2c1.08-1.62 0-5 0-5"/>',
		),
		'leaf'          => array(
			'viewBox' => '0 0 24 24',
			'svg'     => '<path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/>',
		),
		'heart'         => array(
			'viewBox' => '0 0 24 24',
			'svg'     => '<path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/>',
		),
		'info'          => array(
			'viewBox' => '0 0 24 24',
			'svg'     => '<circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>',
		),
	);

	return $icons;
}

/**
 * Render an inline SVG icon by canonical name.
 *
 * @param string $name Icon identifier from gk_icon_registry().
 * @param array  $args Optional: 'class' (extra classes), 'size' (CSS size, e.g. '1em'), 'label' (accessible label).
 * @return string SVG HTML string.
 */
function gk_icon( $name, $args = array() ) {
	$icons = gk_icon_registry();
	$key   = sanitize_key( $name );
	if ( ! isset( $icons[ $key ] ) ) {
		return '';
	}

	$def   = $icons[ $key ];
	$mode  = $def['mode'] ?? 'stroke';
	$class = 'gk-icon gk-icon--' . $key;
	if ( ! empty( $args['class'] ) ) {
		$class .= ' ' . trim( (string) $args['class'] );
	}

	$aria = ! empty( $args['label'] )
		? ' role="img" aria-label="' . esc_attr( $args['label'] ) . '"'
		: ' aria-hidden="true"';

	$style = '';
	if ( ! empty( $args['size'] ) && preg_match( '/^[0-9.]+(px|em|rem)$/', (string) $args['size'] ) ) {
		$size  = (string) $args['size'];
		$style = ' style="width:' . esc_attr( $size ) . ';height:' . esc_attr( $size ) . '"';
	}

	if ( 'fill' === $mode ) {
		$paint = 'fill="currentColor"';
	} else {
		$paint = 'fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"';
	}

	return '<svg class="' . esc_attr( $class ) . '" viewBox="' . esc_attr( $def['viewBox'] ) . '" ' . $paint . ' focusable="false"' . $aria . $style . '>' . $def['svg'] . '</svg>';
}

/**
 * Map a legacy FontAwesome class string (e.g. 'fa-rocket', 'fab fa-instagram') to a local SVG icon.
 *
 * @param string $fa_class FontAwesome class string.
 * @param array  $args     Optional icon display arguments.
 * @return string SVG HTML string (falls back to 'leaf' when unknown).
 */
function gk_icon_from_fa( $fa_class, $args = array() ) {
	$map = array(
		'instagram'         => 'instagram',
		'facebook'          => 'facebook',
		'facebook-f'        => 'facebook',
		'x-twitter'         => 'x',
		'twitter'           => 'x',
		'tiktok'            => 'tiktok',
		'threads'           => 'threads',
		'bluesky'           => 'bluesky',
		'mastodon'          => 'mastodon',
		'youtube'           => 'youtube',
		'whatsapp'          => 'whatsapp',
		'rss'               => 'rss',
		'envelope'          => 'envelope',
		'phone'             => 'phone',
		'globe'             => 'globe',
		'home'              => 'home',
		'map-marker-alt'    => 'location',
		'location-dot'      => 'location',
		'landmark'          => 'landmark',
		'clock'             => 'clock',
		'calendar'          => 'calendar',
		'calendar-plus'     => 'calendar-plus',
		'download'          => 'download',
		'external-link-alt' => 'external-link',
		'arrow-left'        => 'arrow-left',
		'arrow-right'       => 'arrow-right',
		'arrow-up'          => 'arrow-up',
		'bars'              => 'bars',
		'times'             => 'times',
		'search'            => 'search',
		'users'             => 'users',
		'share'             => 'share',
		'rocket'            => 'rocket',
		'leaf'              => 'leaf',
		'heart'             => 'heart',
		'info-circle'       => 'info',
	);

	$tokens = preg_split( '/\s+/', trim( (string) $fa_class ) );
	foreach ( $tokens as $token ) {
		if ( 0 === strpos( $token, 'fa-' ) ) {
			$slug = substr( $token, 3 );
			if ( isset( $map[ $slug ] ) ) {
				return gk_icon( $map[ $slug ], $args );
			}
		}
	}

	return gk_icon( 'leaf', $args );
}

/**
 * Allowed HTML map extending post kses with safe inline SVG icon tags.
 *
 * @return array
 */
function gk_allowed_svg_html() {
	$allowed             = wp_kses_allowed_html( 'post' );
	$allowed['svg']      = array(
		'class'           => true,
		'viewbox'         => true,
		'width'           => true,
		'height'          => true,
		'fill'            => true,
		'stroke'          => true,
		'stroke-width'    => true,
		'stroke-linecap'  => true,
		'stroke-linejoin' => true,
		'focusable'       => true,
		'aria-hidden'     => true,
		'aria-label'      => true,
		'role'            => true,
		'style'           => true,
		'xmlns'           => true,
	);
	$allowed['path']     = array(
		'd'      => true,
		'fill'   => true,
		'stroke' => true,
	);
	$allowed['circle']   = array(
		'cx'     => true,
		'cy'     => true,
		'r'      => true,
		'fill'   => true,
		'stroke' => true,
	);
	$allowed['rect']     = array(
		'x'      => true,
		'y'      => true,
		'width'  => true,
		'height' => true,
		'rx'     => true,
		'ry'     => true,
		'fill'   => true,
		'stroke' => true,
	);
	$allowed['line']     = array(
		'x1' => true,
		'y1' => true,
		'x2' => true,
		'y2' => true,
	);
	$allowed['polyline'] = array(
		'points' => true,
	);
	$allowed['polygon']  = array(
		'points' => true,
	);
	return $allowed;
}
