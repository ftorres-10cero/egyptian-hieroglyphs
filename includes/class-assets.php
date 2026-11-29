<?php
/**
 * Gestión de assets y shortcode del plugin Egyptian Hieroglyphs (MdC).
 *
 * @package EgyptianHieroglyphs
 */

namespace EgyptianHieroglyphs;

defined( 'ABSPATH' ) || exit;

/**
 * Assets del plugin.
 */
class Assets {

	/**
	 * Evita encolar el frontend más de una vez por petición.
	 *
	 * @var false|string false, 'runtime' o 'mdc'.
	 */
	private static $frontend_enqueued = false;

	/**
	 * Registra los scripts y estilos del plugin.
	 */
	public static function register() {
		// Runtime de hierojax (render SVG en frontend y editor).
		wp_register_script(
			'ftorres-hiero-runtime',
			FT_HIERO_PLUGIN_URL . 'assets/hierojax.js',
			array(),
			FT_HIERO_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		// Conversor MdC -> Unicode (solo editor/admin).
		// IMPORTANTE: mdcconversion.js ya incluye el core completo de hierojax
		// (renderer + parser). No debe cargarse junto a hierojax.js en la misma
		// página: ambos declaran clases globales (`Shapes`, `Group`, ...) y el
		// segundo script lanza "Identifier has already been declared".
		wp_register_script(
			'ftorres-hiero-mdc',
			FT_HIERO_PLUGIN_URL . 'assets/mdcconversion.js',
			array(),
			FT_HIERO_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		// CSS de hierojax (editor y frontend).
		wp_register_style(
			'ftorres-hiero-css',
			FT_HIERO_PLUGIN_URL . 'assets/hierojax.css',
			array(),
			FT_HIERO_VERSION
		);
		// Los jeroglíficos se maquetan siempre LTR (data-dir decide la lectura):
		// sin esto se recortan en paneles y temas RTL (árabe, hebreo…).
		wp_add_inline_style( 'ftorres-hiero-css', '.hierojax{direction:ltr;unicode-bidi:isolate}' );

		// La fuente NewGardiner se carga con URL absoluta (ver VENDOR-NOTES.md).
		wp_add_inline_script(
			'ftorres-hiero-runtime',
			self::font_url_inline_script(),
			'before'
		);
		// El editor y el conversor cargan solo mdcconversion.js: la URL de la
		// fuente también debe fijarse antes de ese script (si no, usa la URL
		// relativa y la fuente no carga en el admin).
		wp_add_inline_script(
			'ftorres-hiero-mdc',
			self::font_url_inline_script(),
			'before'
		);
	}

	/**
	 * Encola el CSS de hierojax y la fuente NewGardiner en el lienzo del editor.
	 */
	public static function enqueue_canvas_font() {
		if ( file_exists( FT_HIERO_PLUGIN_DIR . 'assets/fonts/NewGardiner.woff2' ) ) {
			$src = 'url(' . esc_url_raw( plugins_url( 'assets/fonts/NewGardiner.woff2', FT_HIERO_PLUGIN_FILE ) ) . ') format("woff2")';
		} else {
			$src = 'url(https://nederhof.github.io/hierojax/NewGardiner.otf) format("opentype")';
		}
		if ( ! wp_style_is( 'ftorres-hiero-css', 'registered' ) ) {
			self::register();
		}
		// hierojax.css asigna la familia «Hieroglyphic» a los SVG; esta regla
		// va después para que su @font-face apunte al WOFF2 empaquetado.
		wp_register_style( 'ftorres-hiero-canvas-font', false, array( 'ftorres-hiero-css' ), FT_HIERO_VERSION );
		wp_enqueue_style( 'ftorres-hiero-canvas-font' );
		wp_add_inline_style(
			'ftorres-hiero-canvas-font',
			'@font-face{font-family:"Hieroglyphic";src:' . $src . ';font-display:block;}'
		);
	}

	/**
	 * Encola los assets del editor de bloques.
	 */
	public static function enqueue_editor() {
		if ( ! wp_script_is( 'ftorres-hiero-runtime', 'registered' ) ) {
			self::register();
		}

		$asset_file = FT_HIERO_PLUGIN_DIR . 'build/index.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			return;
		}

		$asset = include $asset_file;

		$deps = array_merge(
			$asset['dependencies'],
			array( 'ftorres-hiero-mdc' )
		);

		wp_enqueue_script(
			'ftorres-hiero-block',
			FT_HIERO_PLUGIN_URL . 'build/index.js',
			$deps,
			$asset['version'],
			true
		);
		wp_set_script_translations( 'ftorres-hiero-block', 'egyptian-hieroglyphs-mdc', FT_HIERO_PLUGIN_DIR . 'languages' );

		// Catálogo de signos y categorías para el compositor del bloque.
		wp_add_inline_script(
			'ftorres-hiero-block',
			'window.ftHieroSigns = ' . Settings::sign_catalog_json() . ';' .
			'window.ftHieroI18n = ' . wp_json_encode( Settings::composer_i18n() ) . ';',
			'before'
		);

		wp_enqueue_style(
			'ftorres-hiero-block-editor',
			FT_HIERO_PLUGIN_URL . 'build/index.css',
			array( 'ftorres-hiero-css' ),
			$asset['version']
		);

		// Procesa los spans .hierojax del contenido (p. ej. en el bloque Classic)
		// para que los jeroglíficos se vean también en el editor. Un
		// MutationObserver detecta los spans nuevos sin sondear con temporizadores.
		wp_add_inline_script(
			'ftorres-hiero-block',
			'(function(){var t=null;function run(){t=null;if(typeof hierojax==="undefined"){return;}' .
				'var p=false;document.querySelectorAll(".hierojax").forEach(function(s){' .
					'if(!s.querySelector("svg")&&!s.closest(".ftorres-hiero-preview")&&!s.classList.contains("hierojax-error")){p=true;}});' .
				'if(p){hierojax.processFragments();}}' .
			'function later(){if(!t){t=setTimeout(run,300);}}' .
			'window.addEventListener("DOMContentLoaded",function(){run();' .
				'new MutationObserver(later).observe(document.body,{childList:true,subtree:true});});})();',
			'after'
		);
	}

	/**
	 * Encola los assets del frontend (solo cuando hay contenido jeroglífico).
	 *
	 * @param bool $needs_mdc Si se necesitan shortcodes con transliteración MdC
	 *                        (se carga mdcconversion.js, que ya incluye el
	 *                        renderer completo de hierojax).
	 */
	public static function enqueue_frontend( $needs_mdc = false ) {
		// Ya encolado: solo se cambia de runtime a conversor si ahora hace falta
		// MdC (p. ej. tema de bloques que renderiza un bloque antes que un
		// shortcode MdC). Nunca se cargan los dos: declaran las mismas clases.
		if ( self::$frontend_enqueued ) {
			if ( $needs_mdc && 'runtime' === self::$frontend_enqueued ) {
				wp_dequeue_script( 'ftorres-hiero-runtime' );
				wp_enqueue_script( 'ftorres-hiero-mdc' );
				wp_add_inline_script( 'ftorres-hiero-mdc', self::frontend_process_script( true ), 'before' );
				self::$frontend_enqueued = 'mdc';
			}
			return;
		}
		self::$frontend_enqueued = $needs_mdc ? 'mdc' : 'runtime';

		if ( ! wp_script_is( 'ftorres-hiero-runtime', 'registered' ) ) {
			self::register();
		}

		if ( $needs_mdc ) {
			// mdcconversion.js incluye renderer + parser; nunca junto a hierojax.js.
			wp_enqueue_script( 'ftorres-hiero-mdc' );
			wp_add_inline_script(
				'ftorres-hiero-mdc',
				self::frontend_process_script( true ),
				'before'
			);
		} else {
			wp_enqueue_script( 'ftorres-hiero-runtime' );
			wp_add_inline_script(
				'ftorres-hiero-runtime',
				self::frontend_process_script( false ),
				'before'
			);
		}

		wp_enqueue_style( 'ftorres-hiero-css' );
		wp_enqueue_style(
			'ftorres-hiero-block-style',
			FT_HIERO_PLUGIN_URL . 'build/style-index.css',
			array(),
			FT_HIERO_VERSION
		);
	}

	/**
	 * Shortcode [hiero]...[/hiero].
	 *
	 * Acepta dos formatos de contenido:
	 *  - Codificación Unicode jeroglífica (caracteres U+13000+), una línea por
	 *    fragmento — se renderiza directamente.
	 *  - Transliteración MdC (nTr, ra-ms-sw, <- mn-xpr-ra -> …) — se convierte
	 *    a Unicode en el cliente (requiere mdcconversion.js en el frontend).
	 *
	 * El resultado se envuelve en un <span> inline para integrarse en el texto
	 * (no rompe el párrafo como un <div>).
	 *
	 * @param array|string $atts    Atributos del shortcode.
	 * @param string|null  $content Contenido encerrado.
	 * @return string HTML renderizado.
	 */
	public static function render_shortcode( $atts, $content = null ) {
		$defaults = array(
			'fontsize'  => Settings::default_font_size(),
			'align'     => 'left',
			'color'     => Settings::default_color(),
			'dir'       => 'ltr',
			'sep'       => 0.1,
			'shade'     => 'uniform',
			'linesize'  => 1,
			'separated' => false,
			'label'     => '',
			'caption'   => '',
		);

		$atts = shortcode_atts( $defaults, $atts, 'hiero' );

		$content = trim( (string) $content );
		if ( '' === $content ) {
			return '';
		}

		$fontsize  = max( 8, min( 200, absint( $atts['fontsize'] ) ) );
		$align     = in_array( $atts['align'], array( 'left', 'center', 'right' ), true ) ? $atts['align'] : 'left';
		$dir       = in_array( $atts['dir'], array( 'ltr', 'hrl', 'vlr', 'vrl' ), true ) ? $atts['dir'] : 'ltr';
		$shade     = ( 'hatching' === $atts['shade'] ) ? 'hatching' : 'uniform';
		$sep       = max( 0, min( 0.5, (float) $atts['sep'] ) );
		$linesize  = max( 0.5, min( 3, (float) $atts['linesize'] ) );
		$color     = sanitize_hex_color( $atts['color'] );
		$separated = rest_sanitize_boolean( $atts['separated'] );

		$style = 'font-size:' . $fontsize . 'px;';
		if ( $color ) {
			$style .= 'color:' . $color . ';';
		}

		$span_attrs  = ' class="hierojax" data-type="svg"';
		$span_attrs .= ' data-sep="' . esc_attr( (string) $sep ) . '"';
		$span_attrs .= ' data-linesize="' . esc_attr( (string) $linesize ) . '"';
		$span_attrs .= ' data-shadepattern="' . esc_attr( $shade ) . '"';
		if ( 'ltr' !== $dir ) {
			$span_attrs .= ' data-dir="' . esc_attr( $dir ) . '"';
		}
		if ( $separated ) {
			$span_attrs .= ' data-separated="true"';
		}
		$span_attrs .= ' style="' . esc_attr( $style ) . '"';

		$lines     = preg_split( '/\r\n|\r|\n/', $content );
		$needs_mdc = false;
		// Wrapper inline: se integra en la línea sin interrumpir el texto.
		$label = trim( sanitize_text_field( (string) $atts['label'] ) );
		if ( '' === $label ) {
			$label = self::default_label( $content );
		}
		$caption = trim( sanitize_text_field( (string) $atts['caption'] ) );

		$html  = '<span class="ftorres-hiero" style="display:inline-block;text-align:' . esc_attr( $align ) . ';">';
		$html .= '<span role="img" aria-label="' . esc_attr( $label ) . '">';
		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			if ( self::looks_like_unicode( $line ) ) {
				$html .= '<span' . $span_attrs . '>' . esc_html( $line ) . '</span>';
			} else {
				// Transliteración MdC: se convierte en el cliente (data-mdc).
				$needs_mdc = true;
				$html     .= '<span' . $span_attrs . ' data-mdc="' . esc_attr( $line ) . '">' . esc_html( $line ) . '</span>';
			}
		}
		$html .= '</span>';
		if ( '' !== $caption ) {
			$html .= '<span class="ftorres-hiero-caption">' . esc_html( $caption ) . '</span>';
		}
		$html .= '</span>';

		self::enqueue_frontend( $needs_mdc );

		return $html;
	}

	/**
	 * Texto alternativo por defecto: la transliteración MdC (o un texto genérico
	 * si el contenido ya es Unicode jeroglífico, que los lectores de pantalla no leen).
	 *
	 * @param string $content Contenido (MdC o Unicode), una o varias líneas.
	 * @return string
	 */
	public static function default_label( $content ) {
		$content = trim( preg_replace( '/\s+/u', ' ', (string) $content ) );
		if ( '' === $content || self::looks_like_unicode( $content ) ) {
			return __( 'Egyptian hieroglyphs', 'egyptian-hieroglyphs-mdc' );
		}
		/* translators: %s: MdC transliteration of the hieroglyphic text. */
		return sprintf( __( 'Egyptian hieroglyphs: %s', 'egyptian-hieroglyphs-mdc' ), $content );
	}

	/**
	 * Accesibilidad y pie del bloque, añadidos al renderizar (no cambia el HTML
	 * guardado, así que los bloques existentes siguen siendo válidos).
	 *
	 * @param string $block_content HTML del bloque.
	 * @param array  $block         Datos del bloque.
	 * @return string
	 */
	public static function render_block_a11y( $block_content, $block ) {
		if ( empty( $block['blockName'] ) || 'egyptian-hieroglyphs/hiero' !== $block['blockName'] || '' === trim( (string) $block_content ) ) {
			return $block_content;
		}
		$attrs   = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
		$label   = isset( $attrs['label'] ) ? trim( sanitize_text_field( (string) $attrs['label'] ) ) : '';
		$caption = isset( $attrs['caption'] ) ? trim( sanitize_text_field( (string) $attrs['caption'] ) ) : '';
		if ( '' === $label ) {
			$label = self::default_label( isset( $attrs['mdc'] ) ? (string) $attrs['mdc'] : '' );
		}

		$tags = new \WP_HTML_Tag_Processor( $block_content );
		if ( $tags->next_tag( array( 'class_name' => 'ftorres-hiero' ) ) ) {
			$tags->set_attribute( 'role', 'img' );
			$tags->set_attribute( 'aria-label', $label );
			$block_content = $tags->get_updated_html();
		}

		if ( '' !== $caption ) {
			$align = isset( $attrs['textAlign'] ) && in_array( $attrs['textAlign'], array( 'left', 'center', 'right' ), true ) ? $attrs['textAlign'] : 'left';
			$pos   = strrpos( $block_content, '</div>' );
			if ( false !== $pos ) {
				$block_content = substr( $block_content, 0, $pos ) .
					'</div><p class="ftorres-hiero-caption" style="text-align:' . esc_attr( $align ) . '">' . esc_html( $caption ) . '</p>' .
					substr( $block_content, $pos + 6 );
				// El pie queda fuera del contenedor role="img" para que se lea como texto.
				$block_content = '<div class="ftorres-hiero-figure">' . $block_content . '</div>';
			}
		}
		return $block_content;
	}

	/**
	 * ¿El texto es codificación Unicode jeroglífica (U+13000–U+134FF)?
	 *
	 * @param string $text
	 * @return bool
	 */
	private static function looks_like_unicode( $text ) {
		return (bool) preg_match( '/[\x{13000}-\x{134FF}]/u', $text );
	}

	/**
	 * Script inline que fija la URL absoluta de la fuente NewGardiner.
	 *
	 * Usa la fuente empaquetada (WOFF2, convertida del OTF original; OFL 1.1) si existe; si no (p. ej. instalaciones que no
	 * pudieron incluir el .otf por límites de subida), cae a la copia oficial
	 * en la página de proyecto de HieroJax.
	 *
	 * @return string
	 */
	private static function font_url_inline_script() {
		if ( file_exists( FT_HIERO_PLUGIN_DIR . 'assets/fonts/NewGardiner.woff2' ) ) {
			$font = 'url(' . esc_url_raw( plugins_url( 'assets/fonts/NewGardiner.woff2', FT_HIERO_PLUGIN_FILE ) ) . ') format("woff2")';
		} else {
			$font = 'url(https://nederhof.github.io/hierojax/NewGardiner.otf) format("opentype")';
		}
		return 'window.ftorresHieroFontUrl = ' . wp_json_encode( $font ) . ';';
	}


	/**
	 * Script inline que procesa los fragmentos hierojax al cargar la página.
	 *
	 * Si $with_mdc es true, primero convierte los spans con data-mdc
	 * (transliteración MdC) a codificación Unicode usando mdcsyntax, y después
	 * renderiza todos los fragmentos con hierojax.
	 *
	 * @param bool $with_mdc
	 * @return string
	 */
	private static function frontend_process_script( $with_mdc = false ) {
		if ( $with_mdc ) {
			return 'window.addEventListener("DOMContentLoaded",function(){' .
				'if(typeof mdcsyntax!=="undefined"){' .
					'document.querySelectorAll(".hierojax[data-mdc]").forEach(function(s){' .
						'var mdc=s.getAttribute("data-mdc");if(!mdc)return;' .
						'try{var parsed=mdcsyntax.parse(mdc+"\n");' .
							'var parts=parsed&&parsed.parts?parsed.parts:[];' .
							'var uni=parts.map(function(p){return p&&typeof p.cutByColor==="function"?p.cutByColor().map(function(f){return f.toString()}).join(""):String(p);}).join("");' .
							'if(uni){s.textContent=uni;s.removeAttribute("data-mdc");}' .
						'}catch(e){}});' .
				'}' .
				'if(typeof hierojax!=="undefined"){hierojax.processFragments();}' .
			'});';
		}
		return 'window.addEventListener("DOMContentLoaded",function(){if(typeof hierojax!=="undefined"){hierojax.processFragments();}});';
	}
}
