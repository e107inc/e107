<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * What Admin > Search saves is what the next page that reads the search preferences finds.
 *
 * @see https://github.com/e107inc/e107/issues/4903
 */
class searchHandlerPrefsTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\CorePrefs;
	use \Test\HtmlAttributes;

	const SCRIPT = 'e107_admin/search.php';

	/** @var callable[] put back the stored preference rows the page saves */
	private $restore = array();

	protected function _before()
	{
		$this->restore = array(
			$this->keepStoredPrefs('search_prefs', e107::getConfig('search')),
			$this->keepStoredCorePrefs(),
		);
	}

	protected function _after()
	{
		foreach($this->restore as $restore)
		{
			$restore();
		}
	}

	public function testAnEditedAreaReopensWithTheNumberOfResultsItWasGiven()
	{
		$before = $this->shown('results', $this->openAdminPage(self::SCRIPT, 'edit.c.comments'));
		$chosen = (string) ((int) $before[0] + 7);

		$saved = $this->saveComments($chosen);

		self::assertSame($chosen, $this->resultsOnTheNextPage('comments'), "the site goes on with another value than the one saved:\n".$saved);
		self::assertSame(array($chosen), $this->shown('results', $this->openAdminPage(self::SCRIPT, 'edit.c.comments')), "the edit form shows another value than the one saved:\n".$saved);
		self::assertSame($chosen, $this->storedResults('comments'), "the database holds another value than the one saved:\n".$saved);
	}

	public function testSavingOneAreaKeepsAnotherWhoseCachedCopyIsBehindTheDatabase()
	{
		$this->openAdminPage(self::SCRIPT, 'edit.c.comments');
		$this->storeBehindTheCache('users', '23');

		$saved = $this->saveComments('17');

		self::assertSame('17', $this->storedResults('comments'), "the area was not saved:\n".$saved);
		self::assertSame('23', $this->storedResults('users'), "saving one area put back the cached value of another:\n".$saved);
	}

	public function testSavingAnAreaAgainUnchangedSaysThatNothingChanged()
	{
		$this->saveComments('17');
		$again = $this->saveComments('17');

		self::assertSame(array('info'), self::messageTypes($again, 'no changes were made'), "the page does not say that nothing changed:\n".$again);
	}

	public function testThePreferencesPageShowsWhatItHasJustSaved()
	{
		$chosen = (string) ((int) $this->shownLimit() + 7);
		$saved = $this->savePreferences($chosen);

		self::assertSame(array($chosen), $this->shown('php_limit', $saved), "the page that saved the value shows another one:\n".$saved);
	}

	public function testThePreferencesPageShowsTheStoredValueWhenItsSaveFails()
	{
		$stored = $this->shownLimit();
		$failed = $this->savePreferences((string) ((int) $stored + 7), "(new \\e107\\Reflection\\ReflectionProperty('e_front_model', '_db_errno'))->setValue(e107::getConfig('search'), 1); ");

		self::assertSame(array($stored), $this->shown('php_limit', $failed), "the page shows a value it could not save:\n".$failed);
	}

	/**
	 * @return string the number of results to search the Preferences page opens with
	 */
	private function shownLimit()
	{
		$shown = $this->shown('php_limit', $this->openAdminPage(self::SCRIPT, 'settings'));

		return $shown[0];
	}

	/**
	 * Presses Update on the Preferences page.
	 *
	 * @param string $limit
	 * @param string $seed PHP to run before the page
	 * @return string the page that answers
	 */
	private function savePreferences($limit, $seed = '')
	{
		return $this->post('settings', array(
			'update_prefs'     => 'update',
			'search_restrict'  => (string) e_UC_PUBLIC,
			'search_highlight' => '1',
			'relevance'        => '1',
			'user_select'      => '1',
			'multisearch'      => '1',
			'selector'         => '2',
			'time_restrict'    => '0',
			'time_secs'        => '5',
			'search_sort'      => '0',
			'php_limit'        => $limit,
			'boundary'         => '1',
		), $seed);
	}

	/**
	 * Presses Update on the comments area's form.
	 *
	 * @param string $results
	 * @return string the page that answers
	 */
	private function saveComments($results)
	{
		return $this->post('main.c.comments', array(
			'update_handler' => 'no-value',
			'class'          => (string) e_UC_PUBLIC,
			'chars'          => '150',
			'results'        => $results,
			'pre_title'      => '1',
			'pre_title_alt'  => '',
		));
	}

	/**
	 * Changes an area's number of results in the database alone, as the form did before #4903 was fixed.
	 *
	 * @param string $area
	 * @param string $results
	 */
	private function storeBehindTheCache($area, $results)
	{
		$prefs = e107::unserialize(self::storedPrefsValue('search_prefs'));
		$prefs['core_handlers'][$area]['results'] = $results;

		e107::getDb()->replace('core', array('e107_name' => 'search_prefs', 'e107_value' => e107::serialize($prefs, 'json')));
	}

	/**
	 * @param string $area
	 * @return string the area's number of results as the database holds it
	 */
	private function storedResults($area)
	{
		$areas = self::storedPref('search_prefs', 'core_handlers');

		return $areas[$area]['results'];
	}

	/**
	 * @param string $area
	 * @return string the area's number of results as the next page that asks for it gets it
	 */
	private function resultsOnTheNextPage($area)
	{
		$read = $this->outputOfBootedCli("echo \"\\nRESULTS:\", e107::getConfig('search')->getPref('core_handlers/".$area."/results'), \"\\n\"; ");
		self::assertSame(1, preg_match('/^RESULTS:(.*)$/m', $read, $match), $read);

		return $match[1];
	}

	/**
	 * @param string $query the query string the form posts to
	 * @param array $post
	 * @param string $seed PHP to run before the page
	 * @return string the page that answers
	 */
	private function post($query, array $post, $seed = '')
	{
		return $this->openAdminPage(self::SCRIPT, $query, '0', '$_POST = '.var_export($post, true).'; '.$seed);
	}

	/**
	 * @param string $box the name of a text box
	 * @param string $page
	 * @return string[] the value of each text box of that name on the page
	 */
	private function shown($box, $page)
	{
		$values = $this->attributesOf($page, "//input[@name='".$box."']/@value");
		self::assertCount(1, $values, "the page drew no single '".$box."' box:\n".$page);

		return $values;
	}
}
