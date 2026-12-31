<?php

namespace Helper;

use Test\Poll;
use Test\Rows;

/**
 * The admin area's form for a news item, as a browser meets it.
 */
class NewsForm extends AppFixture
{
	const PAGE = '/e107_admin/newspost.php?mode=main&action=';

	const CREATE = self::PAGE.'create';

	const EDIT = self::PAGE.'edit&id=';

	const SAVE = '#etrigger-submit';

	/** The id of the editor area the form draws for an item's body. */
	const BODY = 'news-body';

	/** The id of the editor area the form draws for an item's extended text. */
	const EXTENDED = 'news-extended';

	const TABLE = E107Base::E107_MYSQL_PREFIX.'news';

	const DATABASE_UPDATE_PROBE = 'e107_tests_database_update_probe.php';

	/** @var bool whether this process has brought the database to the structure the code expects */
	private $databaseIsCurrent = false;

	/**
	 * Bring the tables to the structure the code expects with the admin area's own update routine, once per process; the structure stays for every later test in that process.
	 * A main administrator has to be signed in.
	 *
	 * @return void
	 * @throws \RuntimeException when the routine did not run, as when no main administrator is signed in
	 */
	public function haveCurrentDatabaseStructure()
	{
		if ($this->databaseIsCurrent)
		{
			return;
		}

		$this->app()->writeAppFile(self::DATABASE_UPDATE_PROBE, self::databaseUpdateProbeSource());
		$this->getModule('\Helper\Probe')->_probe(self::DATABASE_UPDATE_PROBE);
		$this->databaseIsCurrent = true;
	}

	/**
	 * @param array $columns the columns this news item is about; {@see Rows::news()} fills in the rest
	 * @return int the item's id
	 */
	public function haveNewsItem(array $columns)
	{
		return (int) $this->db()->haveInDatabase(self::TABLE, Rows::news($columns));
	}

	/**
	 * Store other values in a news item behind the back of whoever has its form open.
	 *
	 * @param int $id
	 * @param array $columns
	 * @return void
	 */
	public function haveNewsItemChanged($id, array $columns)
	{
		$this->db()->updateInDatabase(self::TABLE, $columns, array('news_id' => $id));
	}

	/**
	 * Open the edit form of a news item as whoever is signed in.
	 *
	 * @param int $id
	 * @return void
	 */
	public function amEditingNewsItem($id)
	{
		$this->browser()->amOnPage(self::EDIT.$id);
	}

	/**
	 * Open the create form over a news item somebody submitted, as whoever is signed in.
	 *
	 * @param string $item the text that was submitted
	 * @return void
	 */
	public function amCreatingNewsItemFromSubmitted($item)
	{
		$id = $this->db()->haveInDatabase(E107Base::E107_MYSQL_PREFIX.'submitnews', array(
			'submitnews_name'  => 'somebody',
			'submitnews_title' => 'Editor fixture submitted',
			'submitnews_item'  => $item,
			'submitnews_file'  => '',
		));

		$this->browser()->amOnPage(self::CREATE.'&sub='.$id);
	}

	/**
	 * Submit the form the browser is on, and fail the test when the admin area has not left the form after $timeout seconds.
	 *
	 * @param int $timeout seconds
	 * @return void
	 */
	public function saveNewsItem($timeout = 20)
	{
		$browser = $this->browser();
		$browser->click(self::SAVE);

		$saved = Poll::until(function () use ($browser)
		{
			return strpos($browser->grabFromCurrentUrl(), self::EDIT) === false;
		}, $timeout);

		$this->assertTrue($saved, 'the admin area kept the news form open: '.implode(' | ', $browser->grabMultiple('.alert')));
	}

	/**
	 * @param int $id
	 * @return string the news item's body as stored
	 */
	public function grabNewsBody($id)
	{
		return $this->db()->grabFromDatabase(self::TABLE, 'news_body', array('news_id' => $id));
	}

	/**
	 * @param int $id
	 * @return string the news item's extended text as stored
	 */
	public function grabNewsExtended($id)
	{
		return $this->db()->grabFromDatabase(self::TABLE, 'news_extended', array('news_id' => $id));
	}

	/**
	 * @return string
	 */
	private static function databaseUpdateProbeSource()
	{
		return <<<'PHP'
<?php
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
require_once(e_ADMIN.'update_routines.php');

update_core_database('do');
echo "PROBE_OK\n";
PHP;
	}
}
