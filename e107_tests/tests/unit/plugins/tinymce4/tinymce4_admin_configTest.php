<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * @group plugins
 *
 * The plugin's settings page: the editor engines it offers, and what its save stores as the plugin's `engine` preference.
 */
class tinymce4_admin_configTest extends \Test\Unit
{
	const SETTINGS = 'mode=main&action=prefs';

	/** @var callable[] put back the stored rows a child may have saved */
	private $restore = array();

	protected function _before()
	{
		$this->restore[] = $this->keepStoredCorePrefs();
		$this->restore[] = $this->keepStoredPrefs('plugin_tinymce4', e107::getPlugConfig('tinymce4'));
	}

	protected function _after()
	{
		foreach($this->restore as $restore)
		{
			$restore();
		}
	}

	public function testTheSettingsOfferTheDefaultAndEachEngine()
	{
		$this->haveStoredEngine(null);

		self::assertSame(array('' => LAN_DEFAULT, 'hugerte' => 'HugeRTE', 'tinymce4' => 'TinyMCE 4.9.11'), $this->offered($this->settings()));
	}

	public function testAnUntouchedSaveStoresNoEngineAndTheDefaultStillRuns()
	{
		$this->haveStoredEngine(null);

		$this->save($this->untouchedForm($this->settings(), 'engine'));

		self::assertContains($this->storedEngine(), array(null, ''), 'an untouched save stores no engine\'s name');
		self::assertSame('tinymce4', $this->runningEngine());
	}

	public function testAnUntouchedSaveKeepsTheEngineChosenBefore()
	{
		$this->haveStoredEngine('hugerte');

		$this->save($this->untouchedForm($this->settings(), 'engine'));

		self::assertSame('hugerte', $this->storedEngine());
	}

	/**
	 * @return array[] what the preference held, the option then chosen and saved, and the engine that then runs
	 */
	public function choices()
	{
		return array(
			'the default, over HugeRTE'   => array('hugerte', '', 'tinymce4'),
			'HugeRTE, over nothing'       => array(null, 'hugerte', 'hugerte'),
			'TinyMCE 4, over HugeRTE'     => array('hugerte', 'tinymce4', 'tinymce4'),
		);
	}

	/**
	 * @dataProvider choices
	 * @param string|null $stored
	 * @param string $chosen
	 * @param string $runs
	 */
	public function testTheOptionChosenIsStoredAndRuns($stored, $chosen, $runs)
	{
		$this->haveStoredEngine($stored);

		$this->save(array('engine' => $chosen) + $this->untouchedForm($this->settings(), 'engine'));

		self::assertSame($chosen, $this->storedEngine());
		self::assertSame($runs, $this->runningEngine());
	}

	/**
	 * @param string|null $engine what the plugin's stored `engine` preference holds beside the preferences plugin.xml installs, null for nothing
	 * @return void
	 */
	private function haveStoredEngine($engine)
	{
		$prefs = array('paste_as_text' => 0, 'browser_spellcheck' => 1, 'visualblocks' => 1, 'code_highlight_class' => 'prettyprint linenums');

		if($engine !== null)
		{
			$prefs['engine'] = $engine;
		}

		$this->runInBootedCli("e107::getPlugConfig('tinymce4')->reset()->setPref(".var_export($prefs, true).")->save(false, true, false);");
	}

	/**
	 * @param string $seed PHP to run before the page, e.g. setting $_POST
	 * @return string the settings page
	 */
	private function settings($seed = '')
	{
		return $this->openAdminPage('e107_plugins/tinymce4/admin_config.php', self::SETTINGS, '0', $seed);
	}

	/**
	 * @param array $form what the settings form posts besides its button
	 * @return string the page that answers
	 */
	private function save(array $form)
	{
		return $this->settings(self::postSeed(array('etrigger_save' => 'save') + $form));
	}

	/**
	 * @param string $page
	 * @return string[] by value, the caption of each option of the engine dropdown, in order
	 */
	private function offered($page)
	{
		$document = new DOMDocument();
		@$document->loadHTML($page);
		$offered = array();

		foreach((new DOMXPath($document))->query('//select[@name="engine"]/option') as $option)
		{
			$offered[$option->getAttribute('value')] = $option->textContent;
		}

		self::assertNotEmpty($offered, "the page has no engine dropdown:\n".$page);

		return $offered;
	}

	/**
	 * @return mixed the `engine` preference as the database holds it, null where it holds none
	 */
	private function storedEngine()
	{
		$prefs = self::storedPrefsArray('plugin_tinymce4');

		return isset($prefs['engine']) ? $prefs['engine'] : null;
	}

	/**
	 * @return string the name {@see wysiwyg::getEngine()} gives in a child that reads the stored preferences afresh
	 */
	private function runningEngine()
	{
		$output = $this->outputOfBootedCli("require_once(e_PLUGIN.'tinymce4/wysiwyg_class.php'); \$wysiwyg = new wysiwyg(); \$engine = \$wysiwyg->getEngine(); echo 'ENGINE['.\$engine['name'].']';");
		self::assertSame(1, preg_match('/ENGINE\[(\w*)\]/', $output, $engine), "the child named no engine:\n".$output);

		return $engine[1];
	}
}
