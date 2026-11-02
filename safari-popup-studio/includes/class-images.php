<?php
/**
 * The photo library that ships with the plugin.
 *
 * @package SafariPopupStudio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Bundled photographs.
 *
 * Every photo is a Wikimedia Commons file whose place was checked against its
 * Commons description (all are in Tanzania), with no identifiable people and no
 * other operators' vehicles. Most are CC BY or CC BY-SA, so each popup that uses
 * one shows the credit line by default. Each photo is shipped at 1600 and 800
 * pixels wide as WebP.
 *
 * @since 1.0.0
 */
class Safari_Popup_Images {

	/**
	 * Returns the bundled photos keyed by slug.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array{title:string, alt:string, credit:string, license:string, source:string}>
	 */
	public static function library() {
		return array(
			'serengeti-migration' => array(
				'title'   => __( 'Great Migration, northern Serengeti', 'safari-popup-studio' ),
				'alt'     => __( 'Wildebeest of the Great Migration at the Mara River, Kogatende, northern Serengeti', 'safari-popup-studio' ),
				'credit'  => 'Reginald Victor Runyoro',
				'license' => 'CC BY-SA 4.0',
				'source'  => 'https://commons.wikimedia.org/wiki/File:Great_Migration_in_Kogatende,_Serengeti_by_Tanzania_GET_Safaris.jpg',
			),
			'serengeti-lion'      => array(
				'title'   => __( 'Male lion, Serengeti', 'safari-popup-studio' ),
				'alt'     => __( 'A male lion standing in Serengeti National Park, Tanzania', 'safari-popup-studio' ),
				'credit'  => 'Ankit Gita',
				'license' => 'CC BY 2.0',
				'source'  => 'https://commons.wikimedia.org/wiki/File:Lion,_Serengeti_National_Park_(48788336273).jpg',
			),
			'serengeti-sunrise'   => array(
				'title'   => __( 'Acacia at sunrise, Serengeti', 'safari-popup-studio' ),
				'alt'     => __( 'An acacia tree against the rising sun in Serengeti National Park', 'safari-popup-studio' ),
				'credit'  => 'Daniel Zaas',
				'license' => __( 'Public domain', 'safari-popup-studio' ),
				'source'  => 'https://commons.wikimedia.org/wiki/File:Acacia_tree_on_a_sunrise_safari_at_the_Serengeti_National_Park,_Tanzania.jpg',
			),
			'serengeti-plains'    => array(
				'title'   => __( 'Serengeti plains', 'safari-popup-studio' ),
				'alt'     => __( 'Open Serengeti grassland with a lone acacia tree', 'safari-popup-studio' ),
				'credit'  => 'Bjørn Christian Tørrissen',
				'license' => 'CC BY-SA 3.0',
				'source'  => 'https://commons.wikimedia.org/wiki/File:Serengeti-Landscape-2012.JPG',
			),
			'ngorongoro-crater'   => array(
				'title'   => __( 'Ngorongoro Crater', 'safari-popup-studio' ),
				'alt'     => __( 'The Ngorongoro Crater seen from the rim', 'safari-popup-studio' ),
				'credit'  => 'Thomas Fuhrmann',
				'license' => 'CC BY-SA 4.0',
				'source'  => 'https://commons.wikimedia.org/wiki/File:Ngorongoro_Conservation_Area_2021-01_-_the_crater_from_the_rim.jpg',
			),
			'tarangire-baobab'    => array(
				'title'   => __( 'Baobab, Tarangire', 'safari-popup-studio' ),
				'alt'     => __( 'A large baobab tree beside a track in Tarangire National Park', 'safari-popup-studio' ),
				'credit'  => 'Jorge Láscar',
				'license' => 'CC BY 2.0',
				'source'  => 'https://commons.wikimedia.org/wiki/File:Baobab_in_Tarangire_NP.jpg',
			),
			'mount-meru'          => array(
				'title'   => __( 'Mount Meru, Arusha', 'safari-popup-studio' ),
				'alt'     => __( 'Mount Meru above the forest near Arusha, Tanzania', 'safari-popup-studio' ),
				'credit'  => 'Arnold Tibaijuka',
				'license' => 'CC BY-SA 4.0',
				'source'  => 'https://commons.wikimedia.org/wiki/File:View_of_Mount_Meru_Arusha.jpg',
			),
		);
	}

	/**
	 * Returns one bundled photo with its URLs, or null.
	 *
	 * @since 1.0.0
	 *
	 * @param string $key Photo slug.
	 * @return array|null
	 */
	public static function get( $key ) {
		$library = self::library();

		if ( ! isset( $library[ $key ] ) ) {
			return null;
		}

		$base = SAFARI_POPUP_URL . 'assets/images/' . $key;

		return array_merge(
			$library[ $key ],
			array(
				'key'   => $key,
				'src'   => $base . '-1600.webp',
				'thumb' => $base . '-800.webp',
				'srcset' => $base . '-800.webp 800w, ' . $base . '-1600.webp 1600w',
				'credit_line' => self::credit_line( $library[ $key ]['credit'], $library[ $key ]['license'] ),
			)
		);
	}

	/**
	 * Formats a short credit line.
	 *
	 * @since 1.0.0
	 *
	 * @param string $author  Photographer.
	 * @param string $license Licence short name.
	 * @return string
	 */
	public static function credit_line( $author, $license ) {
		/* translators: 1: photographer, 2: licence name. */
		return sprintf( __( 'Photo: %1$s, %2$s, Wikimedia Commons', 'safari-popup-studio' ), $author, $license );
	}
}
