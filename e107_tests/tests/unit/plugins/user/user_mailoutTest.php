<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The user plugin's unsubscribe check matches a member by id, join time, class and the email address as a string.
 */
class user_mailoutTest extends \Test\Unit
{
	const NAME = 'mailoutcheck';

	/** @var int */
	private $userId;

	protected function _before()
	{
		$this->userId = (int) e107::getDb()->createQueryBuilder()->insert('user')->insertGetId(\Test\Rows::user(array(
			'user_name'      => self::NAME,
			'user_loginname' => self::NAME,
			'user_login'     => 'Mailout Real Name',
			'user_email'     => self::NAME . '@example.test',
			'user_join'      => 1600000000,
			'user_class'     => '3',
		)));
		self::assertGreaterThan(0, $this->userId);
	}

	protected function _after()
	{
		e107::getDb()->createQueryBuilder()->delete('user')->where('user_id', $this->userId)->execute();
	}

	public function testTheCheckMatchesTheMembersOwnLink()
	{
		self::assertEquals(1, $this->check($this->link()));
	}

	public function testTheCheckRefusesAnEmailThatIsNotAString()
	{
		self::assertEmpty($this->check(array('email' => array('value' => 'other@example.test', 'type' => 1)) + $this->link()));
	}

	/**
	 * @dataProvider searchFields
	 */
	public function testEachUserMatchChoiceNarrowsTheRecipients($field, $value)
	{
		$mailout = e107::getAddon('user', 'e_mailout');

		self::assertEquals(1, $mailout->selectInit(array('email_to' => 'all', 'user_search_name' => $field, 'user_search_value' => $value)));

		$mailout->select_close();
	}

	public function searchFields()
	{
		return array(
			'display name' => array('user_name', self::NAME),
			'login'        => array('user_login', 'Mailout Real Name'),
			'email'        => array('user_email', self::NAME . '@example.test'),
		);
	}

	/**
	 * @param array $link
	 * @return mixed what the check answers
	 */
	private function check(array $link)
	{
		return e107::getAddon('user', 'e_mailout')->unsubscribe('check', $link);
	}

	/**
	 * @return array the member's own link to leave class 3, field name => value
	 */
	private function link()
	{
		return array('date' => '1600000000', 'email' => self::NAME . '@example.test', 'id' => (string) $this->userId, 'plugin' => 'user', 'userclass' => '3');
	}
}
