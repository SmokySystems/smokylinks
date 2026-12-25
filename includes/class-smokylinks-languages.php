<?php
/**
 * Included translations.
 *
 * @package SmokyLinks
 */

defined( 'ABSPATH' ) || exit;

/**
 * Uses the translations that come with this plugin, for every WordPress language they cover.
 *
 * They are always complete for the installed version. A language pack in wp-content/languages may
 * lack new texts, and WordPress would then show those in English. A regional variant without
 * translations of its own (for example Moroccan Arabic) uses those of its language.
 */
class SmokyLinks_Languages {

	const DOMAIN = 'smokylinks';

	/** Variant to use for a language when the exact locale is not included. */
	const MAIN = array(
		'ar' => 'ar',
		'bn' => 'bn_BD',
		'de' => 'de_DE',
		'es' => 'es_ES',
		'fa' => 'fa_IR',
		'fr' => 'fr_FR',
		'nl' => 'nl_NL',
		'pt' => 'pt_PT',
		'ta' => 'ta_IN',
		'zh' => 'zh_CN',
	);

	/** Languages with another code that read one of the included ones. */
	const RELATED = array(
		'ary'         => 'ar',
		'arq'         => 'ar',
		'ca_valencia' => 'ca',
		'no'          => 'nb_NO',
	);

	/**
	 * Hook in.
	 */
	public static function init() {
		add_filter( 'load_textdomain_mofile', array( __CLASS__, 'mofile' ), 10, 2 );
		add_filter( 'load_script_translation_file', array( __CLASS__, 'script_file' ), 10, 3 );
		add_action( 'init', array( __CLASS__, 'load' ), 0 );
	}

	/**
	 * Before WordPress 6.8 the folder has to be announced.
	 */
	public static function load() {
		load_plugin_textdomain( self::DOMAIN, false, dirname( plugin_basename( SMOKYLINKS_FILE ) ) . '/languages' ); // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- The included translations need it before WordPress 6.8.
	}

	/**
	 * Path of the included .mo file for a locale.
	 *
	 * @param string $locale WordPress locale.
	 * @return string
	 */
	private static function path( $locale ) {
		return SMOKYLINKS_DIR . 'languages/' . self::DOMAIN . '-' . $locale . '.mo';
	}

	/**
	 * The included locale that fits a WordPress locale, or an empty string.
	 *
	 * @param string $locale WordPress locale.
	 * @return string
	 */
	public static function match( $locale ) {
		static $cache = array();

		$locale = (string) $locale;
		if ( ! preg_match( '/^[A-Za-z0-9_]+$/', $locale ) ) {
			return '';
		}
		if ( ! isset( $cache[ $locale ] ) ) {
			$language         = strtolower( strtok( $locale, '_' ) );
			$cache[ $locale ] = '';
			foreach ( array( $locale, self::RELATED[ $locale ] ?? '', self::RELATED[ $language ] ?? '', self::MAIN[ $language ] ?? '' ) as $candidate ) {
				if ( '' !== $candidate && is_readable( self::path( $candidate ) ) ) {
					$cache[ $locale ] = $candidate;
					break;
				}
			}
		}
		return $cache[ $locale ];
	}

	/**
	 * PHP texts.
	 *
	 * @param string $file   Path WordPress is about to load.
	 * @param string $domain Text domain.
	 * @return string
	 */
	public static function mofile( $file, $domain ) {
		if ( self::DOMAIN !== $domain || ! is_string( $file ) ) {
			return $file;
		}
		$locale = basename( $file, '.mo' );
		if ( 0 === strpos( $locale, self::DOMAIN . '-' ) ) {
			$locale = substr( $locale, strlen( self::DOMAIN ) + 1 );
		}
		$match = self::match( $locale );
		return '' === $match ? $file : self::path( $match );
	}

	/**
	 * Texts of the editor scripts.
	 *
	 * @param string|false $file   Path WordPress is about to load.
	 * @param string       $handle Script handle.
	 * @param string       $domain Text domain.
	 * @return string|false
	 */
	public static function script_file( $file, $handle, $domain ) {
		if ( self::DOMAIN !== $domain || ! is_string( $file ) ) {
			return $file;
		}
		$locale = determine_locale();
		$prefix = self::DOMAIN . '-' . $locale . '-';
		$match  = self::match( $locale );
		if ( '' === $match || 0 !== strpos( basename( $file ), $prefix ) ) {
			return $file;
		}
		$own = dirname( self::path( $match ) ) . '/' . self::DOMAIN . '-' . $match . '-' . substr( basename( $file ), strlen( $prefix ) );
		return is_readable( $own ) ? $own : $file;
	}
}
