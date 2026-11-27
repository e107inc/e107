<?php

/** Regression tests for the user.php delp photo-delete handler and the user_sess field posted on usersettings.php. */
class UserPhotoDeleteCest
{
	const PROBE = 'UserPhotoDeleteProbe.php';

	const MEMBER_PASS = 'Member1Photo!';

	/** Seeded one directory above e_AVATAR_UPLOAD, reached by a ../ climb out of the upload folder. */
	const CANARY_A = 'UserPhotoDeleteCest-canaryA.txt';

	public function _before(AcceptanceTester $I)
	{
		$I->resetAllCookies();
		$I->haveProbe(self::PROBE, $this->probeSource());
	}

	/** (a) A climbing user_sess has its column cleared and the file it climbs to is left alone. */
	public function aClimbingUserSessClearsTheColumnWithoutDeletingTheFile(AcceptanceTester $I)
	{
		$I->wantTo('clear a climbing user_sess without following it to a file outside the upload folder');

		$this->primeUploadFolderForClimb($I);

		$canaryRel = $this->avatarsRel($I).self::CANARY_A;
		$I->writeAppFile($canaryRel, "canary A\n");
		$I->assertTrue($this->fileExists($I, $canaryRel), 'the canary has to exist, or this proves nothing');

		$userId = $I->haveMember('climber', self::MEMBER_PASS, array(
			'user_sess' => '../'.self::CANARY_A,
		));
		$I->loginAsMember('climber', self::MEMBER_PASS);
		$this->postDelp($I, 'self');

		$I->assertTrue($this->fileExists($I, $canaryRel),
			'delp followed a ../ user_sess out of the upload folder and deleted a file outside it');
		$I->assertSame('', $I->grabFromDatabase('e107_user', 'user_sess', array('user_id' => $userId)),
			'the member user_sess column was not cleared');
	}

	/** (b) A member's own avatar photo is kept on disk when the column is cleared. */
	public function aMembersOwnPhotoFileIsKeptWhenTheColumnIsCleared(AcceptanceTester $I)
	{
		$I->wantTo('clear a member own photo column without deleting the file');

		$userId = $I->haveMember('owner', self::MEMBER_PASS);
		$name   = 'ap_'.$this->pad($userId).'_member.jpg';
		$rel    = $this->avatarRel($I).$name;
		$I->writeAppFile($rel, "photo bytes\n");
		$I->updateInDatabase('e107_user', array('user_sess' => $name), array('user_id' => $userId));

		$I->loginAsMember('owner', self::MEMBER_PASS);
		$this->postDelp($I, 'self');

		$I->assertTrue($this->fileExists($I, $rel), 'the member own photo file was deleted');
		$I->assertSame('', $I->grabFromDatabase('e107_user', 'user_sess', array('user_id' => $userId)),
			'the member user_sess column was not cleared');
	}

	/** (c) A users administrator clearing a member's column deletes no file and leaves their own file and column alone. */
	public function anAdminClearingAMembersColumnDeletesNoFiles(AcceptanceTester $I)
	{
		$I->wantTo('clear a member column on an admin delp while deleting no file');

		$memberId = $I->haveMember('victim', self::MEMBER_PASS);
		$adminId  = $I->loginAsDelegatedAdmin('photoadmin', '4');

		$memberName = 'ap_'.$this->pad($memberId).'_member.jpg';
		$adminName  = 'ap_'.$this->pad($adminId).'_admin.jpg';
		$memberRel  = $this->avatarRel($I).$memberName;
		$adminRel   = $this->avatarRel($I).$adminName;
		$I->writeAppFile($memberRel, "member photo\n");
		$I->writeAppFile($adminRel, "admin photo\n");

		$I->updateInDatabase('e107_user', array('user_sess' => $memberName), array('user_id' => $memberId));
		$I->updateInDatabase('e107_user', array('user_sess' => $adminName), array('user_id' => $adminId));

		$this->postDelp($I, 'id.'.$memberId);

		$I->assertTrue($this->fileExists($I, $adminRel), 'the administrator own photo file was deleted');
		$I->assertTrue($this->fileExists($I, $memberRel), 'the targeted member photo file was deleted');
		$I->assertSame('', $I->grabFromDatabase('e107_user', 'user_sess', array('user_id' => $memberId)),
			'the member user_sess column was not cleared');
		$I->assertSame($adminName, $I->grabFromDatabase('e107_user', 'user_sess', array('user_id' => $adminId)),
			'the administrator own user_sess column was changed');
	}

	/** (d) A user_sess posted with the settings form is not saved, while the rest of the form is. */
	public function aPostedUserSessOnTheSettingsFormIsIgnored(AcceptanceTester $I)
	{
		$I->wantTo('ignore a user_sess field posted to the settings form');

		$userId = $I->haveMember('poster', self::MEMBER_PASS, array(
			'user_email' => 'poster@example.test',
			'user_sess'  => 'vkeepD.jpg',
		));
		$I->loginAsMember('poster', self::MEMBER_PASS);

		$I->sendPostRequest('/usersettings.php', array(
			'email'          => 'poster@example.test',
			'hideemail'      => '0',
			'password1'      => '',
			'password2'      => '',
			'user_sess'      => 'ap_9999999_evilD.jpg',
			'e-token'        => $this->settingsToken($I),
			'updatesettings' => 'Update Settings',
		));

		$I->assertSame('vkeepD.jpg', $I->grabFromDatabase('e107_user', 'user_sess', array('user_id' => $userId)),
			'a user_sess posted to the settings form was written to the column');
		$I->assertSame('0', (string) $I->grabFromDatabase('e107_user', 'user_hideemail', array('user_id' => $userId)),
			'the settings form was not saved, so the user_sess check proves nothing');
	}

	/** (e) A signed-out visitor cannot clear a member's column through an exponent-notation id. */
	public function aGuestCannotClearAMembersColumnThroughAnExponentId(AcceptanceTester $I)
	{
		$I->wantTo('refuse a signed-out visitor clearing a member user_sess column through an exponent id');

		$bystanderId = $I->haveMember('bystander', self::MEMBER_PASS, array(
			'user_sess' => 'bystanderkeep.jpg',
		));

		$I->resetAllCookies();
		$I->amOnPage('/login.php');
		$token = $I->grabToken();
		$I->sendPostRequest('/user.php?id.'.$bystanderId.'e-400', array('delp' => '1', 'e-token' => $token));
		$I->seeResponseCodeIs(200);

		$I->assertSame('bystanderkeep.jpg',
			$I->grabFromDatabase('e107_user', 'user_sess', array('user_id' => $bystanderId)),
			'a signed-out visitor cleared a member user_sess column through an exponent id');
	}

	/** Seeds a file in the upload folder, so a sandbox overlay copies the folder up and a path that climbs through it resolves. */
	private function primeUploadFolderForClimb(AcceptanceTester $I)
	{
		$I->writeAppFile($this->avatarRel($I).'UserPhotoDeleteCest-prime.txt', "prime\n");
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $query the user.php query string, e.g. 'self' or 'id.5'
	 */
	private function postDelp(AcceptanceTester $I, $query)
	{
		$I->amOnPage('/usersettings.php');
		$token = $I->grabToken();
		$I->sendPostRequest('/user.php?'.$query, array('delp' => '1', 'e-token' => $token));
	}

	/**
	 * @param AcceptanceTester $I
	 * @return string the session e-token the settings form carries
	 */
	private function settingsToken(AcceptanceTester $I)
	{
		$I->amOnPage('/usersettings.php');

		return $I->grabToken();
	}

	/**
	 * @param AcceptanceTester $I
	 * @return string e_AVATAR_UPLOAD relative to the app root, with a trailing slash
	 */
	private function avatarRel(AcceptanceTester $I)
	{
		$json = $I->grabProbeJson('act=whereami');
		$I->assertNotEmpty($json['avatar_rel'], 'the probe reported the avatar upload path');

		return rtrim($json['avatar_rel'], '/').'/';
	}

	/**
	 * @param AcceptanceTester $I
	 * @return string the avatars folder (parent of e_AVATAR_UPLOAD), with a trailing slash
	 */
	private function avatarsRel(AcceptanceTester $I)
	{
		$upload = rtrim($this->avatarRel($I), '/');

		return (string) substr($upload, 0, strrpos($upload, '/') + 1);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $rel path relative to the app root
	 * @return bool whether the web user can see a file there
	 */
	private function fileExists(AcceptanceTester $I, $rel)
	{
		$json = $I->grabProbeJson('act=exists&rel='.rawurlencode($rel));

		return !empty($json['exists']);
	}

	/**
	 * @param int $id
	 * @return string the id zero-padded to seven digits, as e107 names an avatar upload
	 */
	private function pad($id)
	{
		return str_pad((string) (int) $id, 7, '0', STR_PAD_LEFT);
	}

	/**
	 * @return string a guarded docroot probe that reports e_AVATAR_UPLOAD and file existence
	 */
	private function probeSource()
	{
		return <<<'PHP'
<?php
$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');

$act = isset($_GET['act']) ? (string) $_GET['act'] : '';

if($act === 'whereami')
{
	echo "PROBE_OK\n";
	echo json_encode(array('avatar_rel' => preg_replace('#^\./#', '', e_AVATAR_UPLOAD)));
	exit;
}

if($act === 'exists')
{
	$rel = isset($_GET['rel']) ? (string) $_GET['rel'] : '';
	echo "PROBE_OK\n";
	echo json_encode(array('exists' => ($rel !== '' && is_file(__DIR__.'/'.$rel))));
	exit;
}

echo "PROBE_OK\n";
echo json_encode(array());
PHP;
	}
}
