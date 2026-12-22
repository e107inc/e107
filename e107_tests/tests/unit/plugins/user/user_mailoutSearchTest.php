<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A mail's recipients can be narrowed by the user columns and extended fields its form offers and by no other.
 */
class user_mailoutSearchTest extends \Codeception\Test\Unit
{
	use \Test\MemberRows;

	/** @var int */
	private $userId;

	/** @var array[] e107_user_extended::$fieldDefinitions as the test found it */
	private $fieldDefinitions;

	/** @var array */
	private $post;

	protected function _before()
	{
		$this->post = $_POST;
		$this->fieldDefinitions = e107::getUserExt()->fieldDefinitions;
		$this->userId = $this->haveMemberNamed('Mailout Search Name', 'mailoutsearch');

		self::assertNotFalse(e107::getDb()->update('user', array(
			'user_login'    => 'Mailout Search Real Name',
			'user_password' => 'mailoutsearchpassword',
			'user_sess'     => 'mailoutsearchkey',
			'user_ip'       => 'mailoutsearchip',
			'WHERE'         => 'user_id = '.$this->userId,
		)));
		self::assertNotFalse(e107::getDb()->insert('user_extended', array(
			'user_extended_id'   => $this->userId,
			'user_hidden_fields' => 'mailoutsearchhidden',
		)));
	}

	protected function _after()
	{
		$_POST = $this->post;
		e107::setRegistry('_mailout_admin');
		e107::getUserExt()->fieldDefinitions = $this->fieldDefinitions;
		e107::getDb()->delete('user_extended', 'user_extended_id = '.$this->userId);
		$this->dropMemberRows();
	}

	/**
	 * @dataProvider offeredSearches
	 * @param string $class
	 * @param string $column
	 * @param string $value
	 */
	public function testASearchOnAnOfferedColumnFindsTheMember($class, $column, $value)
	{
		$this->assertRecipients(array($this->userId), $class, array('user_search_name' => $column, 'user_search_value' => $value));
		$this->assertRecipients(array(), $class, array('user_search_name' => $column, 'user_search_value' => 'mailoutsearch nobody'));
	}

	/**
	 * @return array selector, column and part of the member's value in it
	 */
	public static function offeredSearches()
	{
		return self::withEachSelector(array(
			'name'      => array('user_name', 'Search Name'),
			'real name' => array('user_login', 'Search Real'),
			'email'     => array('user_email', 'mailoutsearch@'),
		));
	}

	/**
	 * @dataProvider otherSearches
	 * @param string $class
	 * @param string $column
	 * @param string $value
	 */
	public function testASearchOnAnyOtherColumnFindsNobody($class, $column, $value)
	{
		$this->assertRecipients(array(), $class, array('user_search_name' => $column, 'user_search_value' => $value));
	}

	/**
	 * @return array selector, column and the member's value in it
	 */
	public static function otherSearches()
	{
		return self::withEachSelector(array(
			'password'       => array('user_password', 'mailoutsearchpassword'),
			'activation key' => array('user_sess', 'mailoutsearchkey'),
			'address'        => array('user_ip', 'mailoutsearchip'),
			'not a column'   => array('user_name` OR `user_name', 'Search'),
		));
	}

	/**
	 * @dataProvider extendedSearches
	 * @param string $class
	 * @param string $search
	 */
	public function testASearchOnAnExtendedFieldTheFormOffersFindsTheMember($class, $search)
	{
		$this->haveExtendedField('A field');

		$this->assertRecipients(array($this->userId), $class, array($search.'_name' => 'ue.user_hidden_fields', $search.'_value' => 'mailoutsearchhidden'));
		$this->assertRecipients(array(), $class, array($search.'_name' => 'ue.user_hidden_fields', $search.'_value' => 'mailoutsearch nobody'));
	}

	/**
	 * @dataProvider extendedSearches
	 * @param string $class
	 * @param string $search
	 */
	public function testASearchForZeroIsNotDropped($class, $search)
	{
		$this->haveExtendedField('A field');
		$posted = array('email_to' => 'all', $search.'_name' => 'ue.user_hidden_fields', $search.'_value' => '0');
		$_POST = $posted;

		$selectVals = $this->selector($class)->returnSelectors();

		self::assertEquals($posted, $selectVals);
		$this->assertRecipients(array(), $class, $selectVals);

		self::assertNotFalse(e107::getDb()->update('user_extended', array('user_hidden_fields' => '0', 'WHERE' => 'user_extended_id = '.$this->userId)));
		$this->assertRecipients(array($this->userId), $class, $selectVals);
	}

	/**
	 * @dataProvider extendedSearches
	 * @param string $class
	 * @param string $search
	 */
	public function testTheConfirmationPageShowsASearchForZero($class, $search)
	{
		require_once(e_HANDLER.'mailout_admin_class.php');
		$this->haveExtendedField('A field');
		$selector = $this->selector($class);
		e107::setRegistry('_mailout_admin', new mailoutAdminClass);

		$shown = array_column($selector->showSelect(false, array(
			'email_to'          => 'all',
			'user_search_name'  => 'user_name',
			'user_search_value' => '0',
			$search.'_name'     => 'ue.user_hidden_fields',
			$search.'_value'    => '0',
		)), 'html');

		self::assertContains('user_name  0', $shown);
		self::assertContains('ue.user_hidden_fields 0', $shown);
	}

	/**
	 * @return array selector and one of the form's two extended field searches
	 */
	public static function extendedSearches()
	{
		return self::withEachSelector(array('first' => array('extended_1'), 'second' => array('extended_2')));
	}

	/**
	 * @dataProvider otherExtendedSearches
	 * @param string $class
	 * @param string $search
	 * @param string $column
	 */
	public function testASearchOnAnyOtherExtendedFieldFindsNobody($class, $search, $column)
	{
		$this->assertRecipients(array(), $class, array($search.'_name' => $column, $search.'_value' => 'mailoutsearchhidden'));
	}

	/**
	 * @dataProvider otherExtendedSearches
	 * @param string $class
	 * @param string $search
	 * @param string $column
	 */
	public function testASearchOnASystemExtendedFieldFindsNobody($class, $search, $column)
	{
		$this->haveExtendedField('_system_');

		$this->assertRecipients(array(), $class, array($search.'_name' => $column, $search.'_value' => 'mailoutsearchhidden'));
	}

	/**
	 * @return array selector, extended field search and the name it asks for
	 */
	public static function otherExtendedSearches()
	{
		return self::withEachSelector(array(
			'first, column'       => array('extended_1', 'user_hidden_fields'),
			'first, as the form'  => array('extended_1', 'ue.user_hidden_fields'),
			'second, column'      => array('extended_2', 'user_hidden_fields'),
			'second, as the form' => array('extended_2', 'ue.user_hidden_fields'),
		));
	}

	/**
	 * @param array[] $cases
	 * @return array[] every case once for each class that selects members
	 */
	private static function withEachSelector(array $cases)
	{
		$all = array();

		foreach(array('user_mailout', 'core_mailout') as $class)
		{
			foreach($cases as $name => $case)
			{
				$all[$class.', '.$name] = array_merge(array($class), $case);
			}
		}

		return $all;
	}

	/**
	 * Defines an extended field over the user_hidden_fields column, which every site has.
	 *
	 * @param string $text the field's label, _system_ for one no form shows
	 * @return void
	 */
	private function haveExtendedField($text)
	{
		e107::getUserExt()->fieldDefinitions[] = array('user_extended_struct_name' => 'hidden_fields', 'user_extended_struct_text' => $text);
	}

	/**
	 * @param string $class
	 * @return user_mailout|core_mailout
	 */
	private function selector($class)
	{
		e107::coreLan('mailout', true);
		require_once(e_HANDLER.'mailout_class.php');

		return $class === 'core_mailout' ? new core_mailout : e107::getAddon('user', 'e_mailout');
	}

	/**
	 * @param int[] $expected ids of the members a mail to everyone, narrowed by the search, should go to
	 * @param string $class
	 * @param string[] $search
	 * @return void
	 */
	private function assertRecipients(array $expected, $class, array $search)
	{
		$selector = $this->selector($class);
		$found = array();

		if($selector->selectInit(array('email_to' => 'all') + $search))
		{
			while($row = $selector->selectAdd())
			{
				$found[] = (int) $row['mail_recipient_id'];
			}
		}

		self::assertSame($expected, $found);
	}
}
