<?php

/** A display name stored with markup prints as text where pages list members, for visitors and administrators. */
class StoredDisplayNameCest
{
	use \Test\MemberRows;

	const PROBE_FILE = 'e107_tests_stored_display_name_probe.php';

	/** @var int the member planted with {@see \Test\MemberRows::storedName()} */
	private $memberId;

	public function _before(AcceptanceTester $I)
	{
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());
		preg_match('#^MEMBER:(\d+)$#m', $I->probe('act=plant&'.http_build_query(array('name' => self::storedName(), 'admin' => self::adminsName(self::storedName())))), $match);
		$this->memberId = (int) $match[1];
	}

	public function _after(AcceptanceTester $I)
	{
		$I->probe('act=teardown');
		$I->dropPluginProbe();
	}

	public function theOnlineListPrintsAStoredNameAsText(AcceptanceTester $I)
	{
		$I->amOnPage('/online.php');

		$I->dontSeeInSource('<name-x');
		$I->seeInSource("'>".self::storedNameAsText().'</a>');
		$I->seeInSource(': '.self::storedNameAsText());
	}

	public function theOnlineMenusMemberListPrintsAStoredNameAsText(AcceptanceTester $I)
	{
		$list = $I->probe('act=memberlist');

		$I->assertStringNotContainsString('<name-x', $list);
		$I->assertStringContainsString("'>".self::storedNameAsText().'</a>', $list);
	}

	public function theTopCommentersPrintAStoredNameAsText(AcceptanceTester $I)
	{
		$I->amOnPage('/top.php?0.top.comment.10');

		$I->dontSeeInSource('<name-x');
		$I->seeInSource("'>".self::storedNameAsText().'</a>');
	}

	public function theTopChattersPrintAStoredNameAsText(AcceptanceTester $I)
	{
		$I->amOnPage('/top.php?0.top.chat.10');

		$I->dontSeeInSource('<name-x');
		$I->seeInSource("'>".self::storedNameAsText().'</a>');
	}

	public function theAdminLogPrintsAStoredNameAsText(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/admin_log.php?mode=main&action=list');

		$I->dontSeeInSource('>'.self::storedName().'</a>');
		$I->seeInSource('>'.self::storedNameAsText().'</a>');
	}

	public function theOnlinePanelPrintsAStoredNameAsText(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/admin.php');

		$I->dontSeeInSource('<name-x');
		$I->seeInSource('<td>'.$this->memberId.'.'.self::storedNameAsText().'</td>');
	}

	/** The member actions name a member, and an administrator a main administrator may emulate, as text. */
	public function theUserActionsPrintAStoredNameAsText(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/users.php?mode=main&action=list');

		$I->dontSeeInSource(self::storedName().'</a></li>');
		$I->seeInSource(self::storedNameAsText().'</a></li>');
		$I->dontSeeInSource(self::adminsName(self::storedName()).' (admin area)');
		$I->seeInSource(self::adminsName(self::storedNameAsText()).' (admin area)');
	}

	/**
	 * @param string $name {@see \Test\MemberRows::storedName()} or its text
	 * @return string the same for the administrator a main administrator may emulate
	 */
	private static function adminsName($name)
	{
		return str_replace('name-x', 'name-y', $name);
	}

	/**
	 * @return string
	 */
	private function probeSource()
	{
		return <<<'PHP'
<?php
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}

header('Content-Type: text/plain');

$sql = e107::getDb();
$act = isset($_GET['act']) ? $_GET['act'] : '';

switch($act)
{
	case 'plant':
		$sql->delete('user', "user_loginname = 'e107tests_stored_name'");
		$id = $sql->insert('user', array(
			'user_name'      => (string) $_GET['name'],
			'user_loginname' => 'e107tests_stored_name',
			'user_login'     => '',
			'user_password'  => '',
			'user_email'     => 'e107tests_stored_name@example.invalid',
			'user_join'      => time() + 86400,
			'user_ban'       => 0,
			'user_class'     => '',
			'user_admin'     => 0,
			'user_perms'     => '',
			'user_comments'  => 1,
			'user_chats'     => 1,
		));
		$sql->delete('user', "user_loginname = 'e107tests_stored_admin'");
		$sql->insert('user', array(
			'user_name'      => (string) $_GET['admin'],
			'user_loginname' => 'e107tests_stored_admin',
			'user_login'     => '',
			'user_password'  => '',
			'user_email'     => 'e107tests_stored_admin@example.invalid',
			'user_join'      => time(),
			'user_ban'       => 0,
			'user_class'     => '',
			'user_admin'     => 1,
			'user_perms'     => '1',
		));
		$sql->delete('admin_log', "dblog_eventcode = 'E107TESTDN'");
		$sql->insert('admin_log', array(
			'dblog_datestamp' => time() + 86400,
			'dblog_microtime' => 0,
			'dblog_type'      => 0,
			'dblog_eventcode' => 'E107TESTDN',
			'dblog_user_id'   => $id,
			'dblog_ip'        => '203.0.113.9',
			'dblog_title'     => 'e107tests',
			'dblog_remarks'   => '',
		));
		$sql->delete('online', "online_ip = '".e107::getIPHandler()->ipEncode('203.0.113.9')."'");
		$sql->insert('online', array(
			'online_timestamp' => time(),
			'online_flag'      => 0,
			'online_user_id'   => $id.'.'.(string) $_GET['name'],
			'online_ip'        => e107::getIPHandler()->ipEncode('203.0.113.9'),
			'online_location'  => '/news.php',
			'online_pagecount' => 1,
			'online_active'    => 1,
			'online_agent'     => 'e107tests',
			'online_language'  => e_LAN,
		));
		echo "PROBE_OK plant\n";
		echo 'MEMBER:'.$id."\n";
		break;

	case 'memberlist':
		echo "PROBE_OK memberlist\n";
		echo defined('MEMBER_LIST') ? MEMBER_LIST : 'MEMBER_LIST undefined';
		break;

	case 'teardown':
		$sql->delete('admin_log', "dblog_eventcode = 'E107TESTDN'");
		$sql->delete('online', "online_ip = '".e107::getIPHandler()->ipEncode('203.0.113.9')."'");
		$sql->delete('user', "user_loginname IN ('e107tests_stored_name', 'e107tests_stored_admin')");
		echo "PROBE_OK teardown\n";
		break;
}
PHP;
	}
}
