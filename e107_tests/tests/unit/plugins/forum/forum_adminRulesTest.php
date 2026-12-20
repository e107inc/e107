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
	 * @return array what the rules form posts when nobody touches it
	 */
	private function form()
	{
		$page = $this->openAdminPage(self::SCRIPT, self::RULES);
		$form = $this->untouchedSubmission($page, 'guestrules');
		self::assertNotNull($form, "the form is not on the page:\n".$page);

		return $form;
	}

	/**
	 * @param array $post
	 * @return string the page that answers
	 */
	private function save(array $post)
	{
		return $this->openAdminPage(self::SCRIPT, self::RULES, '0', '$_POST = '.var_export(array('frsubmit' => 'update') + $post, true)." + array('e-token' => defset('e_TOKEN')); ");
	}
}
