<?php

/** Who image.php's avatar handlers answer to, which run after whatever page the dispatcher served. */
class MediaAvatarHandlersPermCest
{
	/** The picker dialog, which any administrator may open. */
	const DIALOG_ROUTE = '/e107_admin/image.php?mode=main&action=dialog&for=news&tagid=news_thumbnail&iframe=1';

	/** The YouTube page, which the Media Manager gate refuses to an administrator holding only the upload permission. */
	const YOUTUBE_ROUTE = '/e107_admin/image.php?mode=main&action=youtube';

	/** Where the avatar report posts back to. */
	const REPORT_ROUTE = '/e107_admin/image.php';

	/** The avatar page, which renders the delete-all button. */
	const AVATAR_ROUTE = '/e107_admin/image.php?mode=main&action=avatar';

	/** A page a news administrator may open, for the session's token. */
	const NEWS_ROUTE = '/e107_admin/newspost.php';

	const NEWS_PERMS = 'H.';

	const UPLOAD_PERMS = 'A1.';

	const MEDIA_PERMS = 'A.';

	/** The member whose avatar the report's delete clears. */
	const MEMBER = 'mmavatarmember';

	/** The member's uploaded avatar, with no file behind it. */
	const AVATAR = '-upload-mmavatarmember.png';

	const PROBE_FILE = 'e107_tests_avatar_handlers_probe.php';

	/** An uploaded avatar no member uses, which the avatar page's delete-all removes. */
	const UNUSED = 'mmavatar-unused.png';

	public function _before(AcceptanceTester $I)
	{
		$I->haveProbe(self::PROBE_FILE, str_replace('%UNUSED%', self::UNUSED, $this->probeSource()));
	}

	public function _after(AcceptanceTester $I)
	{
		$I->probe('act=cleanup');
	}

	public function aNewsAdministratorCannotClearAnAvatarThroughTheDialog(AcceptanceTester $I)
	{
		$I->wantTo('Refuse the avatar delete to a news administrator who posts it to the picker dialog');

		$member = $this->postAvatarDelete($I, self::NEWS_PERMS, self::DIALOG_ROUTE, self::NEWS_ROUTE);

		$I->seeInDatabase('e107_user', array('user_id' => $member, 'user_image' => self::AVATAR));
	}

	public function anUploadAdministratorCannotClearAnAvatarThroughYoutube(AcceptanceTester $I)
	{
		$I->wantTo('Refuse the avatar delete to an administrator holding only A1 who posts it to the YouTube page');

		$member = $this->postAvatarDelete($I, self::UPLOAD_PERMS, self::YOUTUBE_ROUTE, self::DIALOG_ROUTE);

		$I->seeInDatabase('e107_user', array('user_id' => $member, 'user_image' => self::AVATAR));
	}

	public function aNewsAdministratorCannotDeleteUnusedAvatarsThroughTheDialog(AcceptanceTester $I)
	{
		$I->wantTo('Refuse the delete of unused avatars to a news administrator who posts it to the picker dialog');

		$I->assertStringContainsString('UNUSED=present', $this->postDeleteAll($I, self::NEWS_PERMS, self::DIALOG_ROUTE, self::NEWS_ROUTE));
	}

	public function aMediaAdministratorStillClearsAnAvatarFromTheReport(AcceptanceTester $I)
	{
		$I->wantTo('Let an administrator holding A clear an avatar from the avatar report');

		$member = $this->postAvatarDelete($I, self::MEDIA_PERMS, self::REPORT_ROUTE, self::REPORT_ROUTE);

		$I->seeInDatabase('e107_user', array('user_id' => $member, 'user_image' => ''));
	}

	public function aMediaAdministratorStillDeletesUnusedAvatars(AcceptanceTester $I)
	{
		$I->wantTo('Let an administrator holding A delete unused avatars from the avatar page');

		$I->assertStringContainsString('UNUSED=missing', $this->postDeleteAll($I, self::MEDIA_PERMS, self::AVATAR_ROUTE, self::AVATAR_ROUTE));
	}

	public function thePostOfTheFormerAvatarReportChecksNoAvatar(AcceptanceTester $I)
	{
		$I->wantTo('Show the whole Media Manager page for the post that used to open every avatar on the server and to break off');

		$I->haveMember(self::MEMBER, self::MEMBER, array('user_image' => self::AVATAR));

		$this->loginHolding($I, self::MEDIA_PERMS);
		$this->post($I, self::REPORT_ROUTE, array('check_avatar_sizes' => 1), self::REPORT_ROUTE);

		$I->seeResponseCodeIs(200);
		$I->seeInSource('</html>');
		$I->dontSeeInSource('core-image-check-avatar');
	}

	/** Seed the member, then post the report's delete of their avatar to $route as an administrator holding $perms. */
	private function postAvatarDelete(AcceptanceTester $I, $perms, $route, $tokenRoute)
	{
		$member = $I->haveMember(self::MEMBER, self::MEMBER, array('user_image' => self::AVATAR));

		$this->loginHolding($I, $perms);
		$this->post($I, $route, array('submit_avdelete_multi' => 1, 'multiaction' => array($member)), $tokenRoute);

		return $member;
	}

	/** Seed the unused avatar, post the avatar page's delete-all to $route as an administrator holding $perms, and return the probe's answer. */
	private function postDeleteAll(AcceptanceTester $I, $perms, $route, $tokenRoute)
	{
		$I->assertStringContainsString('UNUSED=present', $I->probe('act=seed'));

		$this->loginHolding($I, $perms);
		$this->post($I, $route, array('submit_show_deleteall' => 1), $tokenRoute);

		return $I->probe('act=list');
	}

	private function loginHolding(AcceptanceTester $I, $perms)
	{
		$I->loginAsDelegatedAdmin('mmavatar_'.strtolower(trim($perms, '.')).'_admin', $perms);
	}

	/** Post $fields to $route with the token of the page at $tokenRoute. */
	private function post(AcceptanceTester $I, $route, array $fields, $tokenRoute)
	{
		$fields['e-token'] = $I->grabFreshAdminToken($tokenRoute);

		$I->sendPostRequest($route, $fields);
	}

	private function probeSource()
	{
		return <<<'PHP'
<?php
// Fixture for MediaAvatarHandlersPermCest.
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}

$file = e_AVATAR_UPLOAD.'%UNUSED%';
$act = isset($_GET['act']) ? $_GET['act'] : '';

if($act === 'seed')
{
	is_dir(e_AVATAR_UPLOAD) || mkdir(e_AVATAR_UPLOAD, 0755, true);
	file_put_contents($file, '%UNUSED%');
}

if($act === 'cleanup')
{
	is_file($file) && unlink($file);
	@rmdir(e_AVATAR_UPLOAD);
	@rmdir(dirname(e_AVATAR_UPLOAD));
}

header('Content-Type: text/plain');
echo 'UNUSED='.(is_file($file) ? 'present' : 'missing')."\n";
echo "PROBE_OK\n";
PHP;
	}
}
