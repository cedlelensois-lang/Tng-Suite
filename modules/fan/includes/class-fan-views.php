<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Autres affichages du module Éventail, qui partagent ses données, sa confidentialité et son accès :
 *  - [tng_explorer] (alias [arbre_interactif]) : arbre interactif qui se déroule branche par branche ;
 *  - [tng_events_map] (alias [carte_evenements]) : carte des événements d'une personne (icônes, parcours, liste).
 *  - [tng_migrations] (alias [carte_migrations]) : carte des déplacements des ancêtres, couleur selon la période.
 * (Le modèle « Constellation » est un choix de l'éventail lui-même : [tng_fan model="constellation"].)
 */
class TNGFan_Views {

	const PROVIDERS = array( 'esri_gray', 'osm', 'osm_fr', 'opentopo', 'esri_street', 'esri_topo', 'esri_imagery', 'esri_ocean' );

	public static function init() {
		add_shortcode( 'tng_explorer', array( __CLASS__, 'sc_explorer' ) );
		add_shortcode( 'arbre_interactif', array( __CLASS__, 'sc_explorer' ) );
		add_shortcode( 'tng_migrations', array( __CLASS__, 'sc_migrations' ) );
		add_shortcode( 'carte_migrations', array( __CLASS__, 'sc_migrations' ) );
		add_shortcode( 'tng_events_map', array( __CLASS__, 'sc_events' ) );
		add_shortcode( 'carte_evenements', array( __CLASS__, 'sc_events' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
	}

	public static function register_assets() {
		wp_register_style( 'tngfan-explorer', TNGFAN_URL . 'assets/explorer.css', array(), TNGFAN_VERSION );
		wp_register_script( 'tngfan-explorer', TNGFAN_URL . 'assets/explorer.js', array(), TNGFAN_VERSION, true );
		tngs_js_i18n( 'tngfan-explorer' );
	}

	/** Leaflet : réutilise l'enregistrement du module Heatmap s'il est actif, sinon le fait lui-même. */
	private static function leaflet() {
		if ( function_exists( 'tng_heatmap_register_assets' ) ) {
			tng_heatmap_register_assets();
		} elseif ( ! wp_script_is( 'tng-leaflet', 'registered' ) ) {
			$dir = TNGSUITE_DIR . 'modules/heatmap/assets/vendor/';
			$url = TNGSUITE_URL . 'modules/heatmap/assets/vendor/';
			$css = file_exists( $dir . 'leaflet.css' ) ? $url . 'leaflet.css' : 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
			$js  = file_exists( $dir . 'leaflet.js' ) ? $url . 'leaflet.js' : 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
			wp_register_style( 'tng-leaflet', $css, array(), '1.9.4' );
			wp_register_script( 'tng-leaflet', $js, array(), '1.9.4', true );
			add_filter(
				'script_loader_tag',
				function ( $tag, $handle, $src ) {
					if ( 'tng-leaflet' === $handle && 0 === strpos( $src, 'https://unpkg.com/' ) && false === strpos( $tag, 'integrity=' ) ) {
						$tag = preg_replace( '/<script (?=[^>]*\bsrc=)/', '<script integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin="" ', $tag, 1 );
					}
					return $tag;
				},
				10,
				3
			);
		}
		wp_register_style( 'tngfan-migrations', TNGFAN_URL . 'assets/migrations.css', array( 'tng-leaflet' ), TNGFAN_VERSION );
		wp_register_script( 'tngfan-migrations', TNGFAN_URL . 'assets/migrations.js', array( 'tng-leaflet' ), TNGFAN_VERSION, true );
		tngs_js_i18n( 'tngfan-migrations' );
		wp_register_style( 'tngfan-events', TNGFAN_URL . 'assets/events.css', array( 'tng-leaflet' ), TNGFAN_VERSION );
		wp_register_script( 'tngfan-events', TNGFAN_URL . 'assets/events.js', array( 'tng-leaflet' ), TNGFAN_VERSION, true );
		tngs_js_i18n( 'tngfan-events' );
	}

	/** Données de départ (URL de l'API et jeton) : une seule fois par script. */
	private static function boot( $handle ) {
		static $done = array();
		if ( isset( $done[ $handle ] ) ) {
			return;
		}
		$done[ $handle ] = true;
		wp_add_inline_script(
			$handle,
			'window.TNGFAN_REST = ' . wp_json_encode( array( 'url' => esc_url_raw( rest_url( 'tngfan/v1' ) ), 'nonce' => wp_create_nonce( 'wp_rest' ) ) ) . ';',
			'before'
		);
	}

	/**
	 * Palette d'un affichage : couleurs données dans le shortcode > palette choisie > « Bleu et rose » (défaut).
	 *
	 * @return array [ identifiant, couleurs ]
	 */
	private static function palette( $id, $colors_attr ) {
		$presets = TNGFan_Admin::presets();
		$colors  = TNGFan_Admin::clean_colors( '' !== (string) $colors_attr ? explode( ',', (string) $colors_attr ) : array(), 12 );
		$id      = ( isset( $presets[ $id ] ) || 'custom' === $id ) ? $id : 'bluepink';
		if ( ! $colors ) {
			$colors = TNGFan_Admin::palette_colors( $id );
			if ( ! $colors ) {
				$id     = 'bluepink';
				$colors = $presets['bluepink'][1];
			}
		}
		return array( $id, $colors );
	}

	private static function flag( $v ) {
		return in_array( strtolower( (string) $v ), array( '0', 'no', 'non', 'false', 'off', '' ), true ) ? 0 : 1;
	}

	private static function clean_id( $v ) {
		return preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $v );
	}

	/** Attributs et réglages communs aux deux shortcodes. */
	private static function common( array $a ) {
		list( $pal, $colors ) = self::palette( $a['palette'], $a['colors'] );
		$living               = TNGFan_Front::living_for_shortcode( $a['living'] );
		// Dégradé (carte) : la palette « Bleu et rose » ne passe que par ses deux couleurs principales (bleu → rose), sans les gris.
		$presets = TNGFan_Admin::presets();
		$stops   = ( 'bluepink' === $pal && $colors === $presets['bluepink'][1] ) ? array_slice( $colors, 0, 2 ) : $colors;
		return array(
			'root'    => self::clean_id( '' !== (string) $a['person'] ? $a['person'] : TNGFan_Admin::get( 'default_person' ) ),
			'tree'    => self::clean_id( $a['tree'] ),
			'palette' => $pal,
			'colors'  => $colors,
			'stops'   => $stops,
			'living'  => $living,
			'lsig'    => 'show' === $living ? TNGFan_Front::living_sig() : '',
			'siteUrl' => tngs_site_url(),
		);
	}

	private static function guard_view( $a ) {
		if ( ! TNGFan_Front::can_view() ) {
			return '<p class="tngfan-msg">' . esc_html__( 'Ce graphique est réservé aux utilisateurs autorisés.', 'tng-suite' ) . '</p>';
		}
		$person = self::clean_id( '' !== (string) $a['person'] ? $a['person'] : TNGFan_Admin::get( 'default_person' ) );
		if ( '' === $person ) {
			return current_user_can( 'manage_options' )
				? '<p class="tngfan-msg">' . esc_html__( 'Indiquez la personne de départ, par exemple person="I1".', 'tng-suite' ) . '</p>'
				: '';
		}
		return '';
	}

	/* ------------------------------------------------------------------ Shortcodes */

	public static function sc_explorer( $atts ) {
		$a = shortcode_atts(
			array(
				'person'    => '',
				'tree'      => '',
				'palette'   => 'bluepink',
				'colors'    => '',
				'dates'     => 'years',
				'open'      => '1',
				'nicknames' => '1',
				'search'    => '1',
				'living'    => 'default',
				'height'    => '640',
				'class'     => '',
			),
			$atts,
			'tng_explorer'
		);
		$stop = self::guard_view( $a );
		if ( '' !== $stop ) {
			return $stop;
		}
		$cfg           = self::common( $a );
		$cfg['dates']  = in_array( $a['dates'], array( 'years', 'full' ), true ) ? $a['dates'] : 'years';
		$cfg['open']   = max( 0, min( 3, (int) $a['open'] ) );
		$cfg['nick']   = self::flag( $a['nicknames'] );
		$cfg['search'] = self::flag( $a['search'] );

		wp_enqueue_style( 'tngfan-explorer' );
		wp_enqueue_script( 'tngfan-explorer' );
		self::boot( 'tngfan-explorer' );

		return sprintf(
			'<div class="tngx %s" data-config="%s" style="height:%dpx"><noscript>%s</noscript></div>',
			esc_attr( sanitize_html_class( $a['class'] ) ),
			esc_attr( wp_json_encode( $cfg ) ),
			max( 360, min( 1600, (int) $a['height'] ) ),
			esc_html__( 'Ce graphique nécessite JavaScript.', 'tng-suite' )
		);
	}

	public static function sc_migrations( $atts ) {
		$a = shortcode_atts(
			array(
				'person'   => '',
				'tree'     => '',
				'asc'      => '6',
				'lines'    => '2',
				'spouses'  => '0',
				'children' => '0',
				'search'   => '1',
				'palette'  => 'bluepink',
				'colors'   => '',
				'provider' => '',
				'living'   => 'default',
				'height'   => '480',
				'class'    => '',
			),
			$atts,
			'tng_migrations'
		);
		$stop = self::guard_view( $a );
		if ( '' !== $stop ) {
			return $stop;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return '';
		}
		$prov = '' !== $a['provider'] ? $a['provider'] : get_option( 'tng_map_provider', 'esri_gray' );
		$cfg  = self::common( $a );

		$cfg['asc']      = max( 1, min( TNGFan_Admin::ASC_LIMIT, (int) $a['asc'] ) );
		$cfg['lines']    = max( 1, min( 3, (int) $a['lines'] ) );
		$cfg['spouses']  = self::flag( $a['spouses'] );
		$cfg['kids']     = self::flag( $a['children'] );
		$cfg['search']   = self::flag( $a['search'] );
		$cfg['provider'] = in_array( $prov, self::PROVIDERS, true ) ? $prov : 'esri_gray';
		$cfg['admin']    = current_user_can( 'manage_options' ) ? 1 : 0;
		$cfg['mapHeight'] = max( 320, min( 1200, (int) $a['height'] ) );

		self::leaflet();
		wp_enqueue_style( 'tngfan-migrations' );
		wp_enqueue_script( 'tngfan-migrations' );
		self::boot( 'tngfan-migrations' );

		return sprintf(
			'<div class="tngmig %s" data-config="%s"><noscript>%s</noscript></div>',
			esc_attr( sanitize_html_class( $a['class'] ) ),
			esc_attr( wp_json_encode( $cfg ) ),
			esc_html__( 'Ce graphique nécessite JavaScript.', 'tng-suite' )
		);
	}

	/** Carte d'événements d'une personne : parcours, icônes par type, liste chronologique. */
	public static function sc_events( $atts ) {
		$a = shortcode_atts(
			array(
				'person'    => '',
				'tree'      => '',
				'children'  => '0',
				'lines'     => '1',
				'search'    => '1',
				'provider'  => '',
				'living'    => 'default',
				'height'    => '480',
				'class'     => '',
			),
			$atts,
			'tng_events_map'
		);
		$stop = self::guard_view( $a );
		if ( '' !== $stop ) {
			return $stop;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return '';
		}
		$prov = '' !== $a['provider'] ? $a['provider'] : get_option( 'tng_map_provider', 'esri_gray' );
		$a['palette'] = 'bluepink';
		$a['colors']  = '';
		$cfg  = self::common( $a );

		$cfg['kids']      = self::flag( $a['children'] );
		$cfg['path']      = self::flag( $a['lines'] );
		$cfg['search']    = self::flag( $a['search'] );
		$cfg['provider']  = in_array( $prov, self::PROVIDERS, true ) ? $prov : 'esri_gray';
		$cfg['admin']     = current_user_can( 'manage_options' ) ? 1 : 0;
		$cfg['mapHeight'] = max( 320, min( 1200, (int) $a['height'] ) );

		self::leaflet();
		wp_enqueue_style( 'tngfan-events' );
		wp_enqueue_script( 'tngfan-events' );
		self::boot( 'tngfan-events' );

		return sprintf(
			'<div class="tngev %s" data-config="%s"><noscript>%s</noscript></div>',
			esc_attr( sanitize_html_class( $a['class'] ) ),
			esc_attr( wp_json_encode( $cfg ) ),
			esc_html__( 'Ce graphique nécessite JavaScript.', 'tng-suite' )
		);
	}

	/* ------------------------------------------------------------------ REST */

	public static function routes() {
		foreach ( array( 'node', 'migrations', 'events' ) as $r ) {
			register_rest_route(
				'tngfan/v1',
				'/' . $r,
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'rest_' . $r ),
					'permission_callback' => array( 'TNGFan_Front', 'can_view' ),
				)
			);
		}
	}

	private static function fail( $msg, $status = 400 ) {
		return new WP_Error( 'tngfan', $msg, array( 'status' => $status ) );
	}

	/** Connexion, arbre et vivants d'une requête : [ db, prefix, arbre, masquer ] ou WP_Error. */
	private static function context( WP_REST_Request $req, $person ) {
		$db = tngs_db();
		if ( ! $db ) {
			return self::fail( current_user_can( 'manage_options' ) ? tngs_db_error_message() : tngs_t( 'Connexion à la base TNG impossible.' ), 503 );
		}
		$prefix = tngs_prefix();
		$tree   = TNGFan_Data::resolve_tree( $db, $prefix, self::clean_id( $req->get_param( 'tree' ) ), $person );
		$hide   = TNGFan_Front::hide_for_request( (string) $req->get_param( 'lv' ), (string) $req->get_param( 'ls' ) );
		return array( $db, $prefix, $tree, $hide );
	}

	private static function cached( $key, callable $make ) {
		$mins = (int) TNGFan_Admin::get( 'cache_minutes' );
		if ( $mins > 0 ) {
			$hit = get_transient( $key );
			if ( false !== $hit ) {
				return $hit;
			}
		}
		$data = $make();
		if ( $mins > 0 && ! is_wp_error( $data ) ) {
			set_transient( $key, $data, $mins * MINUTE_IN_SECONDS );
		}
		return $data;
	}

	public static function rest_node( WP_REST_Request $req ) {
		$person = self::clean_id( $req->get_param( 'person' ) );
		if ( '' === $person ) {
			return self::fail( tngs_t( 'Identifiant manquant.' ) );
		}
		$ctx = self::context( $req, $person );
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}
		list( $db, $prefix, $tree, $hide ) = $ctx;
		$key  = 'tngfan_nd_' . md5( wp_json_encode( array( $person, $tree, $hide, $prefix, 'v1', tngs_cache_ver() ) ) );
		$data = self::cached(
			$key,
			function () use ( $db, $prefix, $tree, $hide, $person ) {
				try {
					$n = ( new TNGFan_Data( $db, $prefix, $tree, $hide ) )->node( $person );
				} catch ( Exception $e ) {
					return self::fail( current_user_can( 'manage_options' ) ? $e->getMessage() : tngs_t( 'Erreur de lecture de la base TNG.' ), 500 );
				}
				if ( null === $n ) {
					return self::fail( tngs_t( 'Personne introuvable.' ), 404 );
				}
				$n['tree'] = $tree;
				return $n;
			}
		);
		return is_wp_error( $data ) ? $data : rest_ensure_response( $data );
	}

	public static function rest_migrations( WP_REST_Request $req ) {
		$person = self::clean_id( $req->get_param( 'person' ) );
		if ( '' === $person ) {
			return self::fail( tngs_t( 'Identifiant manquant.' ) );
		}
		$asc   = max( 1, min( TNGFan_Admin::ASC_LIMIT, (int) $req->get_param( 'asc' ) ) );
		$lines = max( 1, min( 3, (int) $req->get_param( 'lines' ) ) );
		$sp    = self::flag( (string) $req->get_param( 'spouses' ) );
		$kd    = self::flag( (string) $req->get_param( 'kids' ) );
		$ctx   = self::context( $req, $person );
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}
		list( $db, $prefix, $tree, $hide ) = $ctx;
		$key  = 'tngfan_mg_' . md5( wp_json_encode( array( $person, $tree, $asc, $lines, $sp, $kd, $hide, $prefix, 'v2', tngs_cache_ver() ) ) );
		$data = self::cached(
			$key,
			function () use ( $db, $prefix, $tree, $hide, $person, $asc, $lines, $sp, $kd ) {
				try {
					$d = ( new TNGFan_Data( $db, $prefix, $tree, $hide ) )->migrations( $person, $asc, $lines, (bool) $sp, (bool) $kd );
				} catch ( Exception $e ) {
					return self::fail( current_user_can( 'manage_options' ) ? $e->getMessage() : tngs_t( 'Erreur de lecture de la base TNG.' ), 500 );
				}
				if ( null === $d ) {
					return self::fail( tngs_t( 'Personne introuvable.' ), 404 );
				}
				$d['tree'] = $tree;
				$d['root'] = $person;
				return $d;
			}
		);
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		// La liste des lieux sans coordonnées n'est donnée qu'aux administrateurs (le nombre reste public).
		$n               = count( $data['missing'] );
		$data['missing'] = current_user_can( 'manage_options' ) ? array_slice( $data['missing'], 0, 60, true ) : array();
		$data['nMissing'] = $n;
		return rest_ensure_response( $data );
	}

	public static function rest_events( WP_REST_Request $req ) {
		$person = self::clean_id( $req->get_param( 'person' ) );
		if ( '' === $person ) {
			return self::fail( tngs_t( 'Identifiant manquant.' ) );
		}
		$kd  = self::flag( (string) $req->get_param( 'kids' ) );
		$ctx = self::context( $req, $person );
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}
		list( $db, $prefix, $tree, $hide ) = $ctx;
		$key  = 'tngfan_ev_' . md5( wp_json_encode( array( $person, $tree, $kd, $hide, $prefix, 'v2', tngs_cache_ver() ) ) );
		$data = self::cached(
			$key,
			function () use ( $db, $prefix, $tree, $hide, $person, $kd ) {
				try {
					$d = ( new TNGFan_Data( $db, $prefix, $tree, $hide ) )->person_events( $person, (bool) $kd );
				} catch ( Exception $e ) {
					return self::fail( current_user_can( 'manage_options' ) ? $e->getMessage() : tngs_t( 'Erreur de lecture de la base TNG.' ), 500 );
				}
				if ( null === $d ) {
					return self::fail( tngs_t( 'Personne introuvable.' ), 404 );
				}
				return $d;
			}
		);
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$n               = count( $data['missing'] );
		$data['missing'] = current_user_can( 'manage_options' ) ? array_slice( $data['missing'], 0, 60, true ) : array();
		$data['nMissing'] = $n;
		if ( ! current_user_can( 'manage_options' ) ) {
			$data['warn'] = '';
		}
		return rest_ensure_response( $data );
	}
}
