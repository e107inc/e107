<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A news notification sent to a user class reaches only its members who may read the item now, and the administrators whose news list shows it.
 */
class newsNotifyRecipientsTest extends \Test\Unit
{
	use \Test\NewsRows;

	/** A class no row defines, held only by whoever carries its number. */
	const STAFF = 5;

	/** A class no row defines, held only by the administrator limited to their own items where the setting names it. */
	const LIMITED = 6;

	/** The administrators whose news list shows every item. */
	const EDITORS = array('newsnotifyeditor', 'newsnotifymain');

	const ALL = array('newsnotifyeditor', 'newsnotifymain', 'newsnotifymember', 'newsnotifyotheradmin', 'newsnotifystaff', 'newsnotifyunderadmins');

	/** @var int[] */
	private $members = array();

	protected function _before()
	{
		foreach(array(
			'newsnotifymember'      => array(),
			'newsnotifystaff'       => array('user_class' => (string) self::STAFF),
			'newsnotifymain'        => array('user_admin' => 1, 'user_perms' => '0'),
			'newsnotifyeditor'      => array('user_admin' => 1, 'user_perms' => 'H1.', 'user_class' => (string) self::LIMITED),
			'newsnotifyotheradmin'  => array('user_admin' => 1, 'user_perms' => 'F.N.'),
			'newsnotifyunderadmins' => array('user_class' => (string) e_UC_MAINADMIN),
		) as $name => $fields)
		{
			$this->members[] = (int) e107::getDb()->insert('user', \Test\Rows::user($fields + array(
				'user_name' => $name, 'user_loginname' => $name, 'user_email' => $name.'@example.test',
			)));
		}
	}

	protected function _after()
	{
		foreach($this->members as $id)
		{
			e107::getDb()->delete('user', 'user_id = '.$id);
		}

		$this->removeNewsItems();
	}

	/**
	 * @return array each notification that shows a news item, and whether its caller passes the item itself or what an admin page does
	 */
	public function notifications()
	{
		return array(
			'posted'                 => array('newspost', 'item'),
			'edited'                 => array('newsupd', 'item'),
			'edited, whole record'   => array('admin_news_updated', 'page'),
			'announced'              => array('admin_news_notify', 'item'),
		);
	}

	/**
	 * @dataProvider notifications
	 * @param string $event
	 * @param string $shape
	 */
	public function testOnlyThoseWhoMayReadTheItemAreSentIt($event, $shape)
	{
		$items = $this->haveNewsItemsAroundTheirDates('e107help notify');
		$staff = $this->haveNewsItem('e107help notify-staff', array('news_class' => (string) self::STAFF));

		self::assertSame(self::ALL, $this->sentTo($event, $this->eventData($shape, $items['current'])));
		self::assertSame(array('newsnotifyeditor', 'newsnotifymain', 'newsnotifystaff'), $this->sentTo($event, $this->eventData($shape, $staff)));

		foreach(array('scheduled', 'ended', 'noone') as $hidden)
		{
			self::assertSame(self::EDITORS, $this->sentTo($event, $this->eventData($shape, $items[$hidden])), $hidden);
		}
	}

	public function testAnEditIsToldOnlyToThoseWhoCouldReadWhatItReplacedToo()
	{
		$draft = $this->eventData('item', $this->haveNewsItem('e107help notify-draft', array('news_class' => (string) e_UC_NOBODY)));
		$published = $this->eventData('page', $this->haveNewsItem('e107help notify-published'));

		self::assertSame(self::EDITORS, $this->sentTo('admin_news_updated', array('oldData' => $draft) + $published));
	}

	public function testADeletedItemIsToldOnlyToThoseWhoCouldReadIt()
	{
		$draft = $this->eventData('page', $this->haveNewsItem('e107help notify-deleted', array('news_class' => (string) e_UC_NOBODY)));
		$this->removeNewsItems();

		self::assertSame(self::EDITORS, $this->sentTo('admin_news_deleted', array('newData' => array('news_id' => $draft['id'])) + $draft));
	}

	public function testAnAdministratorLimitedToTheirOwnItemsIsSentOnlyTheirOwnDrafts()
	{
		$editor = (int) e107::getDb()->createQueryBuilder()->select('user_id')->from('user')->where('user_name', 'newsnotifyeditor')->fetchOne();
		$draft = array('news_class' => (string) e_UC_NOBODY);
		$own = $this->eventData('page', $this->haveNewsItem('e107help notify-own', $draft + array('news_author' => $editor)));
		$other = $this->eventData('page', $this->haveNewsItem('e107help notify-other', $draft));

		self::assertSame(self::EDITORS, $this->sentTo('admin_news_updated', $own, self::LIMITED));
		self::assertSame(array('newsnotifymain'), $this->sentTo('admin_news_updated', $other, self::LIMITED));
	}

	/**
	 * @param string $shape
	 * @param int $id
	 * @return array
	 */
	private function eventData($shape, $id)
	{
		$item = e107::getDb()->createQueryBuilder()->select('*')->from('news')->where('news_id', $id)->fetchRow();

		return $shape === 'item' ? $item : array('newData' => $item, 'oldData' => $item, 'id' => $id, 'table' => 'news', 'plugin' => 'news');
	}

	/**
	 * @param string $event
	 * @param array $data what the event's caller passes it
	 * @param int $limitedClass the class news_limit_to_self names, 0 for none
	 * @return string[] the names of this test's users the notification goes to, with the event set to Members
	 */
	private function sentTo($event, array $data, $limitedClass = 0)
	{
		$php = "require_once(e_HANDLER.'notify_class.php'); \$notify = new notify; ";
		$php .= "e107::getConfig()->set('news_limit_to_self', ".(int) $limitedClass."); ";
		$php .= "\$notify->notify_prefs['event'] = array('".$event."' => array('class' => (string) e_UC_MEMBER, 'include' => '', 'legacy' => '0')); ";
		$php .= "\$method = method_exists(\$notify, 'notify_".$event."') ? 'notify_".$event."' : 'generic'; ";
		$php .= "\$notify->\$method(".var_export($data, true).", '".$event."'); ";
		$php .= "echo print_r(e107::getMessage()->getAll('default', true), true);";

		$printed = $this->outputOfBootedCli($php, '', array('e_DEBUG_NOTIFY' => true));
		self::assertStringContainsString('Mailing is simulated', $printed);
		preg_match_all('#\bnewsnotify[a-z]+\b(?!@)#', $printed, $names);
		$names = array_values(array_unique($names[0]));
		sort($names);

		return $names;
	}
}
