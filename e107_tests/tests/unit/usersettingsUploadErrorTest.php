<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * usersettings.php tells a member about an avatar PHP refused to take, and says nothing of a file box they left empty.
 */
class usersettingsUploadErrorTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;

	const REFUSAL = "The file did not upload. Filename:  'refused.png'";

	public function testAnAvatarOverTheServersLimitIsReported()
	{
		$this->assertStringContainsString(self::REFUSAL, $this->pageAfterSending($this->avatar('refused.png', UPLOAD_ERR_INI_SIZE)));
	}

	public function testAFileBoxLeftEmptyIsNotReported()
	{
		$page = $this->pageAfterSending($this->avatar('', UPLOAD_ERR_NO_FILE));

		$this->assertStringContainsString("name='updatesettings'", $page, 'The settings form was not rendered, so nothing below can be trusted.');
		$this->assertStringNotContainsString('The file did not upload.', $page);
	}

	public function testAFormWithNoFileBoxReachesNoUploadHandler()
	{
		$page = $this->pageAfterSending(array());

		$this->assertStringContainsString("name='updatesettings'", $page, 'The settings form was not rendered, so nothing below can be trusted.');
		$this->assertStringNotContainsString('upload_handler.php', $page);
	}

	/**
	 * @param string $name the avatar's name as the browser sent it
	 * @param int $error the UPLOAD_ERR_* code PHP gave it
	 * @return array as $_FILES holds it
	 */
	private function avatar($name, $error)
	{
		return array('file_userfile' => array(
			'name'     => array('avatar' => $name),
			'type'     => array('avatar' => ''),
			'tmp_name' => array('avatar' => ''),
			'error'    => array('avatar' => $error),
			'size'     => array('avatar' => 0),
		));
	}

	/**
	 * Saves the settings form as the signed-in user, on a site that takes avatars and no photographs.
	 *
	 * @param array $files what $_FILES holds
	 * @return string
	 */
	private function pageAfterSending(array $files)
	{
		$seed = "is_dir(e_AVATAR_UPLOAD) || mkdir(e_AVATAR_UPLOAD, 0755, true); e107::getConfig()->set('avatar_upload', 1)->set('photo_upload', 0); ";
		$seed .= "\$_FILES = " . var_export($files, true) . "; ";
		$seed .= "\$me = e107::user(USERID); \$_POST = array('updatesettings' => 'Update Settings', 'password1' => '', 'password2' => '', ";
		$seed .= "'email' => \$me['user_email'], 'hideemail' => \$me['user_hideemail']); ";

		return $this->renderInBootedCli('usersettings.php', $seed);
	}
}
