<?php

/** usersettings.php stores an avatar or a photograph only while the preference for that kind of upload is on. */
class UsersettingsUploadPrefsCest
{
	const PROBE = 'UsersettingsUploadPrefsProbe.php';

	const PASSWORD = 'Upload1Member!';

	/** @var int */
	private $userId;

	/** @var string */
	private $image;

	public function _before(AcceptanceTester $I)
	{
		$I->haveProbe(self::PROBE, $this->probeSource());
		$this->image = tempnam(sys_get_temp_dir(), 'uploadprefs');
		file_put_contents($this->image, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));

		$I->probe('act=folder');
		$I->haveInstallerFileTypes();
		$this->userId = $I->haveMember('uploadprefs', self::PASSWORD);
	}

	public function _after(AcceptanceTester $I)
	{
		$I->probe('act=clear&id='.$this->userId);
		$I->restoreSitePrefs();
		@unlink($this->image);
	}

	public function nothingIsStoredWhileBothKindsAreOff(AcceptanceTester $I)
	{
		$this->allow($I, 0, 0);
		$I->loginAsMember('uploadprefs', self::PASSWORD);

		$this->upload($I, array('avatar' => 'offavatar.png', 'photo' => 'offphoto.png'));

		$I->assertSame(array(), $this->stored($I), 'an upload the site has turned off was stored');
		$I->assertSame('0', (string) $I->grabFromDatabase('e107_user', 'user_hideemail', array('user_id' => $this->userId)),
			'the rest of the form was not saved, so the empty folder proves nothing');
	}

	public function onlyTheKindThatIsOnIsStored(AcceptanceTester $I)
	{
		$this->allow($I, 0, 1);
		$I->loginAsMember('uploadprefs', self::PASSWORD);

		$this->upload($I, array('avatar' => 'offavatar.png', 'photo' => 'onphoto.png'));

		$I->assertSame(array($this->storedName('onphoto.png')), $this->stored($I));
	}

	public function anAvatarIsStoredAndUsedWhileAvatarsAreOn(AcceptanceTester $I)
	{
		$this->allow($I, 1, 0);
		$I->loginAsMember('uploadprefs', self::PASSWORD);

		$this->upload($I, array('avatar' => 'onavatar.png', 'photo' => 'offphoto.png'));

		$I->assertSame(array($this->storedName('onavatar.png')), $this->stored($I));
		$I->assertSame('-upload-'.$this->storedName('onavatar.png'),
			$I->grabFromDatabase('e107_user', 'user_image', array('user_id' => $this->userId)));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int $avatars
	 * @param int $photos
	 */
	private function allow(AcceptanceTester $I, $avatars, $photos)
	{
		$I->haveSitePrefUntilAfter('avatar_upload', $avatars);
		$I->haveSitePrefUntilAfter('photo_upload', $photos);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param array $names avatar and photo => the name each file is sent under
	 */
	private function upload(AcceptanceTester $I, array $names)
	{
		$files = array();
		foreach ($names as $kind => $name)
		{
			$files[$kind] = array(
				'name' => $name, 'type' => 'image/png', 'tmp_name' => $this->image, 'error' => 0, 'size' => filesize($this->image),
			);
		}

		$I->saveUserSettings('uploadprefs@example.com', array(), array('file_userfile' => $files));
	}

	/**
	 * @param string $name
	 * @return string the name e107 gives this member's upload
	 */
	private function storedName($name)
	{
		return 'ap_'.str_pad((string) $this->userId, 7, '0', STR_PAD_LEFT).'_'.$name;
	}

	/**
	 * @param AcceptanceTester $I
	 * @return string[] the names of this member's files in the avatar upload folder
	 */
	private function stored(AcceptanceTester $I)
	{
		return $I->grabProbeJson('act=list&id='.$this->userId);
	}

	/**
	 * @return string
	 */
	private function probeSource()
	{
		return <<<'PHP'
<?php
$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');

if($_GET['act'] === 'folder' && !is_dir(e_AVATAR_UPLOAD))
{
	mkdir(e_AVATAR_UPLOAD, 0755, true);
}

$files = (array) glob(e_AVATAR_UPLOAD.'ap_'.str_pad((string) (int) (isset($_GET['id']) ? $_GET['id'] : 0), 7, '0', STR_PAD_LEFT).'_*');

if($_GET['act'] === 'clear')
{
	array_map('unlink', $files);
	$files = array();
}

echo "PROBE_OK\n";
echo json_encode(array_map('basename', $files));
PHP;
	}
}
