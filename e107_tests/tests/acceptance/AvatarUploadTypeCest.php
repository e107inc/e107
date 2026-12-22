<?php

/**
 * Which files a member may store as an avatar: pictures, whatever else the site's own list lets members upload.
 */
class AvatarUploadTypeCest
{
	const PASSWORD = 'Picture1Pass!';

	/** A one-pixel PNG, base64-encoded. */
	const PICTURE = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

	/** @var string part of each stored name, so that a file an earlier run left behind is not taken for this one's */
	private $run;

	/** @var string */
	private $folder;

	/** @var string */
	private $upload;

	public function _before(AcceptanceTester $I)
	{
		$this->run = uniqid('', false);
		$this->folder = '/e107_media/'.\Helper\Acceptance::INSTALL_SITE_PATH.'/avatars/upload/';
		$this->upload = tempnam(sys_get_temp_dir(), 'avatar');

		$I->resetAllCookies();
		$I->haveInstallerFileTypes();
		$I->writeAppFile(ltrim($this->folder, '/').$this->run, '');
		$I->haveSitePrefUntilAfter('avatar_upload', 1);
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$I->dropForumProbe();
		unlink($this->upload);
	}

	public function onlyAPictureIsStoredAsAnAvatar(AcceptanceTester $I)
	{
		$member = $I->haveMember('avatartype', self::PASSWORD);
		$I->loginAsMember('avatartype', self::PASSWORD);

		$I->assertTrue($this->isStored($I, $member, 'picture', 'png', base64_decode(self::PICTURE)), 'a picture');
		$I->assertFalse($this->isStored($I, $member, 'archive', 'zip', "PK\x05\x06".str_repeat("\0", 18)), 'an archive');
		$I->assertFalse($this->isStored($I, $member, 'document', 'pdf', "%PDF-1.4\n%%EOF\n"), 'a document');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int $member
	 * @param string $name
	 * @param string $type file extension
	 * @param string $bytes
	 * @return bool whether the site serves the bytes at the stored file's address after the member posted them as an avatar
	 */
	private function isStored(AcceptanceTester $I, $member, $name, $type, $bytes)
	{
		file_put_contents($this->upload, $bytes);
		$name .= $this->run.'.'.$type;

		$I->amOnPage('/usersettings.php');
		$I->sendPostRequestWithFiles('/usersettings.php', array(
			'email'          => 'avatartype@example.com',
			'hideemail'      => '1',
			'password1'      => '',
			'password2'      => '',
			'e-token'        => $I->grabValueFrom('input[name="e-token"]'),
			'updatesettings' => 'Update Settings',
		), array('file_userfile' => array('avatar' => array(
			'name'     => $name,
			'type'     => 'application/octet-stream',
			'tmp_name' => $this->upload,
			'error'    => 0,
			'size'     => strlen($bytes),
		))));

		$I->amOnPage($this->folder.sprintf('ap_%07d_%s', $member, $name));

		return $I->grabPageSource() === $bytes;
	}
}
