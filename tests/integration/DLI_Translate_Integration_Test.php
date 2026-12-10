<?php
/**
 * The custom translation of a label, or the fallback.
 *
 * @package Design_Laboratori_Italia
 */

/**
 * `dli_translate( $label, $fallback )` (`inc/utils.php`): the translation saved in the table
 * `wp_dli_custom_translations` for the label, the theme domain and the current language wins; without it the fallback
 * is returned as it is. The call sites pass `__( $label, 'design_laboratori_italia' )` as the fallback, which
 * `DLI_Translate_Calls_Unit_Test` checks.
 */
class DLI_Translate_Integration_Test extends DLI_Integration_Test_Case {

	/**
	 * The language that was current before the test.
	 *
	 * @var object|false|null
	 */
	private $previous_language = false;

	/**
	 * Create English next to Italian and make sure the table exists.
	 */
	public function set_up() {
		parent::set_up();
		$this->previous_language = PLL()->curlang;

		$language = PLL()->model->languages->add(
			array(
				'name'   => 'English',
				'slug'   => 'en',
				'locale' => 'en_US',
				'rtl'    => false,
				'flag'   => 'gb',
			)
		);
		if ( is_wp_error( $language ) ) {
			$this->fail( 'Cannot create the English language: ' . $language->get_error_message() );
		}

		dli_create_the_tables();
	}

	/**
	 * Put back the current language.
	 */
	public function tear_down() {
		PLL()->curlang = $this->previous_language;
		parent::tear_down();
	}

	/**
	 * Make a language the current one.
	 *
	 * @param string $slug Language slug.
	 */
	private function use_language( $slug ) {
		PLL()->curlang = PLL()->model->get_language( $slug );
	}

	/**
	 * Save a custom translation; the row is rolled back with the test.
	 *
	 * @param string $label       Label in Italian.
	 * @param string $lang        Language slug.
	 * @param string $translation Custom translation.
	 * @param string $domain      Text domain.
	 */
	private function save_translation( $label, $lang, $translation, $domain = 'design_laboratori_italia' ) {
		global $wpdb;
		$saved = $wpdb->insert(
			$wpdb->prefix . 'dli_custom_translations',
			array(
				'label'       => $label,
				'domain'      => $domain,
				'lang'        => $lang,
				'translation' => $translation,
			)
		);
		$this->assertSame( 1, $saved, 'Cannot save the custom translation: ' . $wpdb->last_error );
	}

	/**
	 * A custom translation of the current language wins over the fallback.
	 */
	public function test_custom_translation_of_the_current_language_wins() {
		$this->save_translation( 'Responsabile', 'en', 'Principal investigator' );
		$this->use_language( 'en' );

		$this->assertSame( 'Principal investigator', dli_translate( 'Responsabile', 'Manager' ) );
	}

	/**
	 * Without a custom translation the fallback is returned as it is.
	 */
	public function test_without_custom_translation_the_fallback_is_returned() {
		$this->use_language( 'en' );

		$this->assertSame( 'Participants', dli_translate( 'Partecipanti', 'Participants' ) );
	}

	/**
	 * A custom translation of another language is not used.
	 */
	public function test_custom_translation_of_another_language_is_ignored() {
		$this->save_translation( 'Responsabile', 'it', 'Referente' );
		$this->use_language( 'en' );

		$this->assertSame( 'Manager', dli_translate( 'Responsabile', 'Manager' ) );

		$this->use_language( 'it' );

		$this->assertSame( 'Referente', dli_translate( 'Responsabile', 'Responsabile' ) );
	}

	/**
	 * A custom translation saved for another text domain is not used.
	 */
	public function test_custom_translation_of_another_domain_is_ignored() {
		$this->save_translation( 'Responsabile', 'en', 'Owner', 'other_domain' );
		$this->use_language( 'en' );

		$this->assertSame( 'Manager', dli_translate( 'Responsabile', 'Manager' ) );
	}

	/**
	 * An empty custom translation does not hide the fallback.
	 */
	public function test_empty_custom_translation_gives_the_fallback() {
		$this->save_translation( 'Partecipanti', 'en', '' );
		$this->use_language( 'en' );

		$this->assertSame( 'Participants', dli_translate( 'Partecipanti', 'Participants' ) );
	}
}
