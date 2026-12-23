<?php

/**
 * The label of an extended user field, and the label or name of its category, as the pages of the site and of the admin area show them.
 */
class ExtendedFieldLabelPagesCest
{
	const STRUCT = 'e107_user_extended_struct';

	/** Quotes in a tag as e107 stores them. */
	const FORMATTED = '<em title=&quot;x onclick=uelabelgo()&#039; y&quot;>Tea</em>';

	const HANDLER = 'Cup <b onclick=&quot;uelabelgo()&quot;>size</b>';

	const PERCENT = '%3Cb onclick=uelabelgo()%3EMilk%3C/b%3E&quot; onclick=&quot;uelabelgo()&quot; x=&quot;';

	const ANY_HANDLER = '//*[@onclick="uelabelgo()" or @onclick="uelabelgo()\'"]';

	/** @var string[] */
	private $columns = array();

	public function _before(AcceptanceTester $I)
	{
		$text = $this->haveRow($I, 'uelabelcat', self::FORMATTED, array('user_extended_struct_type' => 0));
		$name = $this->haveRow($I, self::HANDLER, '', array('user_extended_struct_type' => 0));

		$this->haveField($I, 'uelabelone', self::FORMATTED, $text);
		$this->haveField($I, 'uelabeltwo', self::HANDLER, $name);
		$this->haveField($I, 'uelabelthree', self::PERCENT, 0);
		$this->haveField($I, 'uelabelfour', 'Tom&#039;s R&amp;D + 50%25', 0);
	}

	public function _after(AcceptanceTester $I)
	{
		foreach($this->columns as $column)
		{
			$I->getDbModule()->_getDbh()->exec('ALTER TABLE e107_user_extended DROP COLUMN '.$column);
		}

		$this->columns = array();
	}

	public function theColumnMenuOfTheUserListShowsALabelAsItsPageDoes(AcceptanceTester $I)
	{
		$list = '/e107_admin/users.php?mode=main&action=list';

		$I->loginAsAdmin();
		$I->sendPostRequest($list, array('etrigger_ecolumns' => 1, 'e-columns' => array_merge(array('user_name'), $this->columns), 'e-token' => $I->grabFreshAdminToken($list)));
		$I->amOnPage($list);

		$I->see('Tea', '.col-selection-list label em');
		$I->see('Cup size', '.col-selection-list label');
		$I->see('%3Cb onclick=uelabelgo()%3EMilk%3C/b%3E" onclick="uelabelgo()" x="', '.col-selection-list label');
		$I->see("Tom's R&D + 50%25", '.col-selection-list label');
		$I->see("Tom's R&D + 50%25", 'th');
		$I->dontSeeElement(self::ANY_HANDLER);
	}

	public function theFormForAMemberShowsTheLabels(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/users.php?mode=main&action=edit&id=1');

		$I->see('Tea', 'em');
		$I->see('Cup size', 'td');
		$I->see("Tom's R&D + 50%25", 'td');
		$I->dontSeeElement(self::ANY_HANDLER);
	}

	public function aMembersSettingsShowACategoryAsATab(AcceptanceTester $I)
	{
		$I->haveMember('uelabelmember', 'UeLabelPass1');
		$I->loginAsMember('uelabelmember', 'UeLabelPass1');
		$I->amOnPage('/usersettings.php');

		$I->see('Tea', '.nav-tabs em');
		$I->see('Cup size', '.nav-tabs');
		$I->see("Tom's R&D + 50%25", 'label');
		$I->dontSeeElement(self::ANY_HANDLER);
	}

	public function theAlternateAuthenticationPageShowsLabelsAndNames(AcceptanceTester $I)
	{
		$this->haveRow($I, self::HANDLER, 'Milk', array());
		$I->havePluginInstalled('alt_auth');
		$I->loginAsAdmin();
		$I->amOnPage('/e107_plugins/alt_auth/alt_auth_conf.php');

		$I->see('Tea', 'td em');
		$I->see('Cup size', 'td');
		$I->see('Cup <b onclick="uelabelgo()">size</b>', 'td');
		$I->dontSeeElement(self::ANY_HANDLER);

		$I->dropPluginInstall('alt_auth');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $name
	 * @param string $label as stored
	 * @param int $category
	 */
	private function haveField(AcceptanceTester $I, $name, $label, $category)
	{
		$I->getDbModule()->_getDbh()->exec('ALTER TABLE e107_user_extended ADD user_'.$name.' TEXT');
		$this->columns[] = 'user_'.$name;
		$this->haveRow($I, $name, $label, array('user_extended_struct_parent' => $category));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $name as stored
	 * @param string $label as stored
	 * @param array $row
	 * @return int
	 */
	private function haveRow(AcceptanceTester $I, $name, $label, array $row)
	{
		return $I->haveInDatabase(self::STRUCT, \Test\Rows::userExtendedStruct($row + array(
			'user_extended_struct_name'       => $name,
			'user_extended_struct_text'       => $label,
			'user_extended_struct_type'       => 1,
			'user_extended_struct_read'       => 0,
			'user_extended_struct_write'      => 253,
			'user_extended_struct_applicable' => 253,
		)));
	}
}
