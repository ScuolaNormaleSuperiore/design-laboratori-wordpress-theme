<?php
/**
 * Unit tests that keep the labels of dli_translate() translatable.
 *
 * dli_translate( $label, $fallback ) gives the custom translation saved in the table wp_dli_custom_translations, or
 * the fallback. The fallback must be written at the call site as a literal gettext call,
 * dli_translate( 'Label', __( 'Label', 'design_laboratori_italia' ) ), so that the extraction of the strings (Loco
 * Translate, wp i18n make-pot) finds it: a label passed to gettext through a variable is never extracted, and a sync of
 * the catalogue drops its translation (this is how "Responsabile" and "Partecipanti" lost theirs).
 *
 * @package Design_Laboratori_Italia
 */

use PHPUnit\Framework\TestCase;

/**
 * Calls of dli_translate() in the theme.
 */
class DLI_Translate_Calls_Unit_Test extends TestCase {

	/**
	 * Folders searched recursively, relative to the theme; the root PHP files are searched too.
	 *
	 * @var string[]
	 */
	const FOLDERS = array( 'inc', 'page-templates', 'template-parts' );

	/**
	 * Folders left out: bundled libraries.
	 *
	 * @var string[]
	 */
	const SKIPPED = array( 'inc/vendor/' );

	/**
	 * Text domain of the theme.
	 *
	 * @var string
	 */
	const DOMAIN = 'design_laboratori_italia';

	/**
	 * Any call of dli_translate(), not its definition.
	 *
	 * @var string
	 */
	const ANY_CALL = '/(?<!function )\bdli_translate\s*\(/';

	/**
	 * The only accepted shape of a call: a literal label and a literal gettext call of the theme domain.
	 *
	 * @var string
	 */
	const WELL_FORMED_CALL = "/\\bdli_translate\\(\\s*'((?:[^'\\\\]|\\\\.)*)'\\s*,\\s*__\\(\\s*'((?:[^'\\\\]|\\\\.)*)'\\s*,\\s*'([^']*)'\\s*\\)\\s*\\)/";

	/**
	 * The theme root.
	 *
	 * @return string
	 */
	private function theme_root() {
		return dirname( __DIR__, 2 );
	}

	/**
	 * The first-party PHP files of the theme, relative to its root, with forward slashes.
	 *
	 * @return string[]
	 */
	private function php_files() {
		$root  = $this->theme_root();
		$files = array();

		foreach ( glob( $root . '/*.php' ) as $file ) {
			$files[] = basename( $file );
		}

		foreach ( self::FOLDERS as $folder ) {
			$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/' . $folder, FilesystemIterator::SKIP_DOTS ) );
			foreach ( $iterator as $file ) {
				if ( 'php' !== $file->getExtension() ) {
					continue;
				}
				$relative = str_replace( '\\', '/', substr( $file->getPathname(), strlen( $root ) + 1 ) );
				foreach ( self::SKIPPED as $skipped ) {
					if ( 0 === strpos( $relative, $skipped ) ) {
						continue 2;
					}
				}
				$files[] = $relative;
			}
		}

		sort( $files );
		return $files;
	}

	/**
	 * Every call of dli_translate() in the theme, as the source text of the file and the offset of the call.
	 *
	 * @return array<int, array{file: string, line: int, code: string}>
	 */
	private function calls() {
		$calls = array();
		foreach ( $this->php_files() as $file ) {
			$source = (string) file_get_contents( $this->theme_root() . '/' . $file );
			if ( ! preg_match_all( self::ANY_CALL, $source, $matches, PREG_OFFSET_CAPTURE ) ) {
				continue;
			}
			foreach ( $matches[0] as $match ) {
				$offset  = $match[1];
				$calls[] = array(
					'file' => $file,
					'line' => substr_count( substr( $source, 0, $offset ), "\n" ) + 1,
					'code' => substr( $source, $offset, 300 ),
				);
			}
		}
		return $calls;
	}

	/**
	 * The translated strings of the English catalogue, by msgid; only single-line entries are read.
	 *
	 * @return array<string, string>
	 */
	private function english_catalogue() {
		$po = (string) file_get_contents( $this->theme_root() . '/languages/en_US.po' );
		preg_match_all( '/^msgid "((?:[^"\\\\]|\\\\.)*)"\r?\nmsgstr "((?:[^"\\\\]|\\\\.)*)"\r?$/m', $po, $matches, PREG_SET_ORDER );

		$catalogue = array();
		foreach ( $matches as $match ) {
			$catalogue[ stripcslashes( $match[1] ) ] = stripcslashes( $match[2] );
		}
		return $catalogue;
	}

	/**
	 * The theme calls dli_translate() somewhere: otherwise this test checks nothing.
	 */
	public function test_the_theme_calls_dli_translate() {
		$this->assertNotEmpty( $this->calls(), 'No call of dli_translate() found: check the folders searched by this test.' );
	}

	/**
	 * Every call passes a literal label and the same label in a literal gettext call of the theme domain.
	 */
	public function test_every_call_has_a_literal_gettext_fallback() {
		$wrong = array();
		foreach ( $this->calls() as $call ) {
			$location = $call['file'] . ':' . $call['line'];
			if ( ! preg_match( self::WELL_FORMED_CALL, $call['code'], $parts ) || 0 !== strpos( $call['code'], $parts[0] ) ) {
				$wrong[] = $location . ' is not dli_translate( \'Label\', __( \'Label\', \'' . self::DOMAIN . '\' ) )';
				continue;
			}
			if ( $parts[1] !== $parts[2] ) {
				$wrong[] = $location . ' uses the label "' . $parts[1] . '" with the fallback "' . $parts[2] . '"';
			}
			if ( self::DOMAIN !== $parts[3] ) {
				$wrong[] = $location . ' uses the text domain "' . $parts[3] . '"';
			}
		}
		$this->assertSame( array(), $wrong );
	}

	/**
	 * Every label passed to dli_translate() has an English translation in the catalogue.
	 */
	public function test_every_label_is_translated_in_english() {
		$catalogue = $this->english_catalogue();
		$missing   = array();
		foreach ( $this->calls() as $call ) {
			if ( ! preg_match( "/^\\bdli_translate\\s*\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", $call['code'], $parts ) ) {
				continue;
			}
			$label = str_replace( array( "\\'", '\\\\' ), array( "'", '\\' ), $parts[1] );
			if ( '' === ( $catalogue[ $label ] ?? '' ) && ! isset( $missing[ $label ] ) ) {
				$missing[ $label ] = $label . ' (' . $call['file'] . ':' . $call['line'] . ')';
			}
		}
		$this->assertSame( array(), array_values( $missing ), 'Labels of dli_translate() without an English translation in languages/en_US.po.' );
	}
}
