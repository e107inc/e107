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
 * The rules page of the forum admin and its save, in a booted child as the CLI main admin, with the plugin installed for its tables.
 */
class forum_adminRulesTest extends \Test\Unit
{
	use \Test\InstalledPlugins;
	use \Test\EditorAreas;

	/** A text e_parse::toDB() gives back as it is. */
	const PLAIN = '[html]<p>Be kind.</p>[/html]';

	const CHANGED = '[html]<p>Be kinder.</p>[/html]';

	const SCRIPT = 'e107_plugins/forum/forum_admin.php';

	const RULES = 'mode=main&action=rules';

	/** @var string[] the row type of each rules text, by the name of its box */
	private static $types = array('guestrules' => 'forum_rules_guest', 'memberrules' => 'forum_rules_member', 'adminrules' => 'forum_rules_admin');

	/** @var array[] the rules rows found before the test */
	private $rowsWere;

	protected function _before()
	{
		$this->installPluginFor('forum', 'forum_post');
		$this->rowsWere = e107::getDb()->createQueryBuilder()->select('*')->from('generic')->whereIn('gen_type', array_values(self::$types))->fetchAll();
		$this->dropRules();
	}

	protected function _after()
	{
		$this->dropRules();

		foreach($this->rowsWere as $row)
		{
			e107::getDb()->createQueryBuilder()->insert('generic')->values($row)->execute();
		}

		$this->uninstallInstalledPlugins();
	}

	/**
	 * @return array[] the stored text of each data set
	 */
	public function storedTexts()
	{
		return array('a text' => array(self::PLAIN), 'an empty text' => array(''));
	}

	/**
	 * @dataProvider storedTexts
	 * @param string $text
	 */
	public function testARulesSaveThatChangesNothingAddsNoRow($text)
	{
		$this->haveRules($text, $text, $text);

		$this->save($this->form());
		$this->save($this->form());

		self::assertSame(array('guestrules' => array(array($text, 1)), 'memberrules' => array(array($text, 1)), 'adminrules' => array(array($text, 1))), $this->rows());
	}

	public function testASaveUpdatesTheRowOfARuleThatHasOneAndAddsARowForARuleThatHasNone()
	{
		$this->haveRules(self::PLAIN, null, null);

		$this->save(array('guestrules' => self::CHANGED, 'memberrules' => self::PLAIN, 'member_active' => '1', 'adminrules' => self::PLAIN) + $this->form());

		self::assertSame(array('guestrules' => array(array(self::CHANGED, 1)), 'memberrules' => array(array(self::PLAIN, 1)), 'adminrules' => array(array(self::PLAIN, 0))), $this->rows());
	}

	public function testAnUntickedBoxTurnsItsRuleOffWithoutAWarning()
	{
		$this->haveRules(self::PLAIN, self::PLAIN, self::PLAIN);
		$form = $this->form();
		unset($form['guest_active']);

		$page = $this->save($form);

		self::assertReadNoMissingKey('guest_active', $page, 'the save read the box nobody ticked');
		self::assertSame(array('guestrules' => array(array(self::PLAIN, 0)), 'memberrules' => array(array(self::PLAIN, 1)), 'adminrules' => array(array(self::PLAIN, 1))), $this->rows());
	}

	public function testTheRulesSavedUntouchedKeepTheirStoredTexts()
	{
		$this->haveRules(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('font'));

		$this->save($this->form(self::editorSeed()), self::editorSeed());

		self::assertSame($this->oneRowEach(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('font'), 1), $this->rows());
	}

	/**
	 * @return array the name of each rules box
	 */
	public function boxes()
	{
		return array('the guests\' rules' => array('guestrules'), 'the members\' rules' => array('memberrules'), 'the administrators\' rules' => array('adminrules'));
	}

	/**
	 * @dataProvider boxes
	 * @param string $edited
	 */
	public function testAnEditedRulesTextIsFilteredAsBeforeAndTheOthersAreKept($edited)
	{
		$this->haveRules(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('font'));
		$form = $this->form(self::editorSeed());

		$this->save(array($edited => str_replace('red text', 'edited text', $form[$edited])) + $form, self::editorSeed());

		self::assertSame(array_merge($this->oneRowEach(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('font'), 1), array($edited => array(array(\Test\EditorFixtures::FONT_EDITED_FILTERED, 1)))), $this->rows());
	}

	public function testRulesTheRequestListsAsUntouchedKeepTheirStoredTextsAndTheListIsStoredNowhere()
	{
		$this->haveRules(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('font'));

		$this->save(array(
			'e-untouched' => array('guestrules', 'memberrules', 'adminrules', 'k4w2-listed'),
			'guestrules'  => 'Something else altogether',
			'memberrules' => 'Something else altogether',
			'adminrules'  => 'Something else altogether',
		) + $this->form(self::editorSeed()), self::editorSeed());

		self::assertSame($this->oneRowEach(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('font'), 1), $this->rows());

		foreach(e107::getDb()->createQueryBuilder()->select('*')->from('generic')->whereIn('gen_type', array_values(self::$types))->fetchAll() as $row)
		{
			self::assertStringNotContainsString('untouched', implode(' ', $row));
			self::assertStringNotContainsString('k4w2-listed', implode(' ', $row));
		}
	}

	public function testAListOfUntouchedAreasKeepsNothingWhereNoRulesAreStored()
	{
		$this->save(array(
			'e-untouched' => array('guestrules', 'memberrules', 'adminrules'),
			'guestrules'  => \Test\EditorCorpus::stored('font'),
			'memberrules' => \Test\EditorCorpus::stored('font'),
			'adminrules'  => \Test\EditorCorpus::stored('font'),
		) + $this->form(self::editorSeed()), self::editorSeed());

		self::assertSame($this->oneRowEach(\Test\EditorFixtures::FONT_FILTERED, \Test\EditorFixtures::FONT_FILTERED, \Test\EditorFixtures::FONT_FILTERED, 0), $this->rows());
	}

	public function testARulesTextAreaIsMarkedOnlyWhereItShowsAStoredText()
	{
		$this->haveRules(\Test\EditorCorpus::stored('font'), '', null);
		$page = $this->page(null, self::editorSeed());

		self::assertTrue($this->marked($page, 'guestrules'), 'the guests\' rules are stored');
		self::assertFalse($this->marked($page, 'memberrules'), 'the members\' rules are stored empty');
		self::assertFalse($this->marked($page, 'adminrules'), 'the administrators\' rules have no row');
	}

	public function testStoredZerosAreNeitherMarkedNorKeptAndTheirUntouchedSaveStoresWhatItStoredBefore()
	{
		$this->haveRules('0', '0', '0');
		$page = $this->page(null, self::editorSeed());

		$this->save($this->untouchedForm($page, 'guestrules'), self::editorSeed());

		self::assertSame(array(false, false, false), array($this->marked($page, 'guestrules'), $this->marked($page, 'memberrules'), $this->marked($page, 'adminrules')));
		self::assertSame($this->oneRowEach('', '', '', 1), $this->rows());
	}

	public function testEveryRulesBoxShowsItsTextAsTheFirstBoxDoesToAViewerTheEditorGivesNoRichText()
	{
		$this->haveRules('Be kind %3Cb%3Ehere%3C/b%3E', 'Be kind %3Cb%3Ehere%3C/b%3E', 'Be kind %3Cb%3Ehere%3C/b%3E');

		$page = $this->page(null, self::editorSeed()."e107::getConfig()->set('post_html', e_UC_NOBODY); ");

		self::assertSame($this->shown($page, 'guestrules'), $this->shown($page, 'memberrules'));
		self::assertSame($this->shown($page, 'guestrules'), $this->shown($page, 'adminrules'));
	}

	public function testThePageThatAnswersARulesSaveShowsTheTextsNowStored()
	{
		$answer = $this->save(array('guestrules' => \Test\EditorCorpus::stored('font'), 'memberrules' => \Test\EditorCorpus::stored('font'), 'adminrules' => \Test\EditorCorpus::stored('font')) + $this->form(self::editorSeed()), self::editorSeed());
		$page = $this->page(null, self::editorSeed());

		foreach(array_keys(self::$types) as $name)
		{
			self::assertSame($this->textArea($page, $name), $this->textArea($answer, $name));
			self::assertTrue($this->marked($answer, $name), $name.' is stored now');
		}
	}

	/**
	 * @param string|null $guests null for no row
	 * @param string|null $members null for no row
	 * @param string|null $administrators null for no row
	 */
	private function haveRules($guests, $members, $administrators)
	{
		foreach(array_combine(array_values(self::$types), array($guests, $members, $administrators)) as $type => $text)
		{
			if($text !== null)
			{
				e107::getDb()->createQueryBuilder()->insert('generic')->values(array('gen_type' => $type, 'gen_datestamp' => 0, 'gen_user_id' => 0, 'gen_ip' => '', 'gen_intdata' => 1, 'gen_chardata' => $text))->execute();
			}
		}
	}

	private function dropRules()
	{
		e107::getDb()->createQueryBuilder()->delete('generic')->whereIn('gen_type', array_values(self::$types))->execute();
	}

	/**
	 * @return array[] the text and the active flag of every row of each rule, by the name of the rule's box
	 */
	private function rows()
	{
		$rows = array();

		foreach(self::$types as $name => $type)
		{
			$rows[$name] = array();

			foreach(e107::getDb()->createQueryBuilder()->select('gen_chardata', 'gen_intdata')->from('generic')->where('gen_type', $type)->fetchAll() as $row)
			{
				$rows[$name][] = array($row['gen_chardata'], (int) $row['gen_intdata']);
			}
		}

		return $rows;
	}

	/**
	 * @param string $seed PHP to run before the page
	 * @return array what the rules form posts when nobody touches it
	 */
	private function form($seed = '')
	{
		return $this->untouchedForm($this->page(null, $seed), 'guestrules');
	}

	/**
	 * @param array $post
	 * @param string $seed PHP to run before the page
	 * @return string the page that answers
	 */
	private function save(array $post, $seed = '')
	{
		return $this->page(array('frsubmit' => 'update') + $post, $seed);
	}

	/**
	 * @param string $guests
	 * @param string $members
	 * @param string $administrators
	 * @param int $active
	 * @return array[] what rows() gives where each rule has one row, with these texts and this active flag
	 */
	private function oneRowEach($guests, $members, $administrators, $active)
	{
		return array('guestrules' => array(array($guests, $active)), 'memberrules' => array(array($members, $active)), 'adminrules' => array(array($administrators, $active)));
	}

	/**
	 * @param array|null $post what to post to the rules page, or null to fetch it
	 * @param string $seed PHP to run before the page
	 * @return string the page; the stored core preferences are put back after it
	 */
	private function page($post = null, $seed = '')
	{
		$seed .= self::postSeed($post);
		$restorePrefs = $this->keepStoredCorePrefs();

		try
		{
			return $this->openAdminPage(self::SCRIPT, self::RULES, '0', $seed);
		}
		finally
		{
			call_user_func($restorePrefs);
		}
	}

	/**
	 * @param string $page
	 * @param string $name
	 * @return string what the text area of that name holds, as the page's source has it
	 */
	private function shown($page, $name)
	{
		return (string) substr(strstr($this->textArea($page, $name), '>'), 1);
	}
}
