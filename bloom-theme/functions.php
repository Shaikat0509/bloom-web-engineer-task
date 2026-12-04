<?php
/**
 * Bloom theme: the few things a block theme can't do in theme.json or templates.
 *
 * - one source of truth for the business details and the FAQ (used by the visible page AND the
 *   JSON-LD, so the two can never disagree)
 * - meta description, Open Graph tags and JSON-LD for the Get Started page
 * - small performance clean-ups
 *
 * @package Bloom
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BLOOM_THEME_VERSION', '2.0.0' );

/**
 * Business details (name, address, phone). Facts come from the knowledge base in the test pack;
 * the street address is a fictional placeholder (the knowledge base has none) — see README.
 */
function bloom_theme_business(): array {
	return array(
		'name'          => 'Bloom Home Services',
		'description'   => __( 'Bloom Home Services helps older people live safely and independently at home.', 'bloom' ),
		'phone_display' => '1800 160 401',
		'phone_tel'     => '1800160401',          // For tel: links (dials from any Australian phone).
		'phone_intl'    => '+61-1800-160-401',    // For structured data.
		'street'        => '12 Garden Lane',
		'locality'      => 'Bloomfield North',
		'region'        => 'NSW',
		'postcode'      => '2000',
		'country'       => 'AU',
		'areas'         => array( 'Bloomfield North', 'Bloomfield South', 'Riverside' ),
		'hours_display' => __( 'Monday to Friday, 8:30 am – 5:00 pm. Closed weekends and public holidays.', 'bloom' ),
	);
}

/**
 * The FAQ shown on the Get Started page and in its FAQPage JSON-LD. Every answer comes from
 * ai-agent/knowledge.md — no invented prices, services or areas.
 *
 * @return array<int, array{q: string, a: string}>
 */
function bloom_theme_faqs(): array {
	$b = bloom_theme_business();
	return array(
		array(
			'q' => __( 'What services does Bloom provide?', 'bloom' ),
			'a' => __( 'Domestic help (cleaning, laundry, shopping), personal care (showering, dressing, grooming), meal preparation and delivered meals, transport to appointments, and light garden and home maintenance. We do not provide nursing procedures, medication changes or 24-hour live-in care.', 'bloom' ),
		),
		array(
			'q' => __( 'Which areas do you cover?', 'bloom' ),
			/* translators: %s: list of suburbs. */
			'a' => sprintf( __( 'We currently visit clients in %s only.', 'bloom' ), wp_sprintf_l( '%l', $b['areas'] ) ),
		),
		array(
			'q' => __( 'Can I use my Support at Home funding, and how much does it cost?', 'bloom' ),
			'a' => __( 'Yes. We work with clients on government-funded home care (Support at Home) and with private-pay clients. Costs depend on your care plan, so a Care Adviser explains them on your free intro call.', 'bloom' ),
		),
		array(
			'q' => __( 'How soon can my services start?', 'bloom' ),
			'a' => __( 'After your free intro call, a Care Adviser checks your needs and funding and you agree a care plan together. Services usually start within 1–2 weeks.', 'bloom' ),
		),
		array(
			'q' => __( 'When can I call you?', 'bloom' ),
			/* translators: 1: phone number, 2: office hours. */
			'a' => sprintf( __( 'Call %1$s, %2$s Bloom is not an emergency service: if someone is hurt, unwell or in danger, call 000 immediately.', 'bloom' ), $b['phone_display'], $b['hours_display'] ),
		),
	);
}

/** The logo: a flower made of five petals, and the business name. */
function bloom_theme_logo(): string {
	$petals = '';
	foreach ( array( 0, 72, 144, 216, 288 ) as $angle ) {
		$petals .= '<path transform="rotate(' . $angle . ' 24 24)" d="M24 23C15 17 16 7 24 3c8 4 9 14 0 20z"/>';
	}
	return '<a class="bl-logo" href="' . esc_url( home_url( '/get-started/' ) ) . '">'
		. '<svg aria-hidden="true" viewBox="0 0 48 48" width="44" height="44"><g fill="currentColor">' . $petals . '</g><circle cx="24" cy="24" r="4" fill="#f4b942"/></svg>'
		. '<span>Bloom<small>' . esc_html__( 'Home Services', 'bloom' ) . '</small></span></a>';
}

/**
 * A responsive photo: AVIF, then WebP, then JPEG. The browser downloads only the size it needs, and
 * width/height reserve the space so nothing jumps.
 *
 * @param string $name     File name start in assets/images (made by tools/build-images.py).
 * @param string $alt      Alternative text.
 * @param string $sizes    How wide the photo is shown.
 * @param bool   $priority True for the first photo on the page (loads straight away).
 */
function bloom_theme_picture( string $name, string $alt, string $sizes, bool $priority ): string {
	$sources = '';
	foreach ( array( 'avif', 'webp' ) as $type ) {
		$set = array();
		foreach ( array( 480, 800, 1200, 1600 ) as $width ) {
			$set[] = get_theme_file_uri( "assets/images/{$name}-{$width}.{$type}" ) . " {$width}w";
		}
		$sources .= '<source type="image/' . $type . '" srcset="' . esc_attr( implode( ', ', $set ) ) . '" sizes="' . esc_attr( $sizes ) . '">';
	}
	return '<picture class="bl-photo">' . $sources . '<img src="' . esc_url( get_theme_file_uri( "assets/images/{$name}-1200.jpg" ) )
		. '" width="1200" height="800" alt="' . esc_attr( $alt ) . '" ' . ( $priority ? 'fetchpriority="high" decoding="sync"' : 'loading="lazy" decoding="async"' ) . '></picture>';
}

/** Is this the Get Started page? (The page with the slug "get-started".) */
function bloom_theme_is_get_started(): bool {
	return is_page( 'get-started' );
}

/* -------------------------------------------------------------------------
 * Assets and clean-up
 * ---------------------------------------------------------------------- */

add_action(
	'wp_enqueue_scripts',
	static function (): void {
		wp_enqueue_style( 'bloom', get_stylesheet_uri(), array(), BLOOM_THEME_VERSION );
	}
);

// After the form is sent (or has errors) the page reloads at the top. On a phone the form is further
// down, so bring the message into view.
add_action(
	'wp_footer',
	static function (): void {
		if ( bloom_theme_is_get_started() ) {
			wp_print_inline_script_tag( "document.querySelector('.bloom-errors,.bloom-success')?.scrollIntoView({block:'center'});" );
		}
	}
);

// Reword two of the plugin's translatable texts for this page: the button says what the visitor gets,
// and the phone hint fits on one line.
add_filter(
	'gettext_bloom-intake',
	static function ( string $translation, string $text ): string {
		$reworded = array(
			'Send' => __( 'Request my free call', 'bloom' ),
			'Australian mobile or landline, e.g. 0412 345 678 or 02 9876 5432' => __( 'Australian, e.g. 0412 345 678', 'bloom' ),
		);
		return $reworded[ $text ] ?? $translation;
	},
	10,
	2
);

// The emoji detection script and styles are inline JS/CSS on every page, for emoji the system
// already renders. Removing them saves bytes and a script on the critical path.
remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
remove_action( 'wp_print_styles', 'print_emoji_styles' );

// Let editors write the page's meta description in the "Excerpt" box.
add_action(
	'init',
	static function (): void {
		add_post_type_support( 'page', 'excerpt' );
	}
);

/* -------------------------------------------------------------------------
 * SEO: title, meta description, Open Graph, JSON-LD (Get Started page only)
 * ---------------------------------------------------------------------- */

/** The page's meta description: its excerpt if an editor wrote one, otherwise a default. */
function bloom_theme_get_started_description(): string {
	$excerpt = trim( wp_strip_all_tags( (string) get_post_field( 'post_excerpt', get_queried_object_id() ) ) );
	if ( '' !== $excerpt ) {
		return $excerpt;
	}
	return __( 'Get started with Bloom Home Services: book a free 20-minute intro call. In-home help for older people in Bloomfield North, Bloomfield South and Riverside. Support at Home and private clients.', 'bloom' );
}

// Title: "Get Started: Free Intro Call | Bloom Home Services" (WordPress adds the site name).
add_filter(
	'document_title_parts',
	static function ( array $parts ): array {
		if ( bloom_theme_is_get_started() ) {
			$parts['title'] = __( 'Get Started: Book a Free Intro Call', 'bloom' );
		}
		return $parts;
	}
);
add_filter(
	'document_title_separator',
	static function (): string {
		return '|';
	}
);

add_action(
	'wp_head',
	static function (): void {
		if ( ! bloom_theme_is_get_started() ) {
			return;
		}
		$b           = bloom_theme_business();
		$description = bloom_theme_get_started_description();
		$url         = get_permalink();
		$image       = get_theme_file_uri( 'assets/images/hero-1200.jpg' );

		echo '<meta name="description" content="' . esc_attr( $description ) . '">' . "\n";

		// Open Graph: how the page looks when shared (Facebook, LinkedIn, messaging apps).
		$og = array(
			'og:type'        => 'website',
			'og:site_name'   => $b['name'],
			'og:locale'      => 'en_AU',
			'og:title'       => wp_get_document_title(),
			'og:description' => $description,
			'og:url'         => $url,
			'og:image'       => $image,
			'og:image:alt'   => __( 'A smiling older woman holding a cup of tea', 'bloom' ),
		);
		foreach ( $og as $property => $content ) {
			echo '<meta property="' . esc_attr( $property ) . '" content="' . esc_attr( $content ) . '">' . "\n";
		}
		echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
	},
	1
);

/**
 * JSON-LD for the Get Started page, as one @graph:
 * - LocalBusiness: who Bloom is, where, when, and which areas it serves (NAP matches the footer)
 * - WebSite: the site the page belongs to
 * - FAQPage (the page itself; a subtype of WebPage): the same questions and answers shown on the page
 */
add_action(
	'wp_head',
	static function (): void {
		if ( ! bloom_theme_is_get_started() ) {
			return;
		}
		$b    = bloom_theme_business();
		$home = home_url( '/' );
		$url  = get_permalink();

		$questions = array();
		foreach ( bloom_theme_faqs() as $faq ) {
			$questions[] = array(
				'@type'          => 'Question',
				'name'           => $faq['q'],
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => $faq['a'],
				),
			);
		}

		$graph = array(
			'@context' => 'https://schema.org',
			'@graph'   => array(
				array(
					'@type'                     => 'LocalBusiness',
					'@id'                       => $home . '#business',
					'name'                      => $b['name'],
					'description'               => $b['description'],
					'url'                       => $home,
					'telephone'                 => $b['phone_intl'],
					'image'                     => get_theme_file_uri( 'assets/images/hero-1200.jpg' ),
					'address'                   => array(
						'@type'           => 'PostalAddress',
						'streetAddress'   => $b['street'],
						'addressLocality' => $b['locality'],
						'addressRegion'   => $b['region'],
						'postalCode'      => $b['postcode'],
						'addressCountry'  => $b['country'],
					),
					'areaServed'                => array_map(
						static fn( string $area ): array => array(
							'@type' => 'Place',
							'name'  => $area,
						),
						$b['areas']
					),
					'openingHoursSpecification' => array(
						'@type'     => 'OpeningHoursSpecification',
						'dayOfWeek' => array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday' ),
						'opens'     => '08:30',
						'closes'    => '17:00',
					),
				),
				array(
					'@type'     => 'WebSite',
					'@id'       => $home . '#website',
					'url'       => $home,
					'name'      => $b['name'],
					'publisher' => array( '@id' => $home . '#business' ),
					'inLanguage' => 'en-AU',
				),
				array(
					'@type'       => array( 'WebPage', 'FAQPage' ),
					'@id'         => $url . '#webpage',
					'url'         => $url,
					'name'        => wp_get_document_title(),
					'description' => bloom_theme_get_started_description(),
					'isPartOf'    => array( '@id' => $home . '#website' ),
					'about'       => array( '@id' => $home . '#business' ),
					'inLanguage'  => 'en-AU',
					'mainEntity'  => $questions,
				),
			),
		);

		// JSON_HEX_TAG turns < and > into < / >, so no value can close the <script> tag.
		echo '<script type="application/ld+json">' . wp_json_encode( $graph, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . '</script>' . "\n";
	},
	2
);
