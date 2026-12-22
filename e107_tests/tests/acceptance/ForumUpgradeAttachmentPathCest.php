<?php

/**
 * The 1.0 upgrade moves into the forum's attachments only files that sit directly in e107_files/public under the name of an attachment, whatever path a post names.
 */
class ForumUpgradeAttachmentPathCest
{
	const UPDATE = '/e107_plugins/forum/forum_update.php';

	/** A file of the site that is none of the forum's. */
	const OUTSIDE = 'e107_tests_upgrade_outside.txt';

	const UPLOAD = '1230090820_2_FT0_upgrade.txt';
	const THUMB = '1230090820_2_FT0_upgrade_.txt';

	/** A guest's upload as 0.7.0 to 0.7.11 named it, which defined no USERID for a guest. */
	const GUEST_UPLOAD = '1130090820_USERID_FT0_upgrade.txt';

	const AVATAR = 'e107_files/public/avatars/ap_5_fixture.txt';

	/** A public upload, which 1.0 kept in the same folder with the time before its name when that was taken. */
	const DOWNLOAD = 'e107_files/public/1230090820_e107_tests_pricelist.txt';

	const STAYED = 'forum-upgrade-file-stayed';

	/** @var array */
	private $ids;

	/** @var string */
	private $dir;

	/** @var string where the upgrade puts an image's smaller copy, once the folder is there */
	private $thumbs;

	public function _before(AcceptanceTester $I)
	{
		$I->haveForumPluginInstalled();
		$this->ids = $I->haveForumStructure();
		$this->dir = $I->haveForumAttachmentDir(1);
		$this->thumbs = str_replace('/plugins/forum/', '/files/plugins/forum/', dirname($this->dir)).'/thumb/';
		$I->writeAppFile($this->thumbs.'index.html', '');

		foreach (array(self::OUTSIDE, self::AVATAR, self::DOWNLOAD, 'e107_files/public/'.self::UPLOAD, 'e107_files/public/'.self::THUMB, 'e107_files/public/'.self::GUEST_UPLOAD) as $file)
		{
			$I->writeAppFile($file, self::STAYED);
		}
	}

	public function _after(AcceptanceTester $I)
	{
		$I->removeAppPath(self::OUTSIDE);
		$I->removeAppPath(self::AVATAR);
		$I->removeAppPath(self::DOWNLOAD);
		$I->removeAppPath('e107_files/public/'.self::UPLOAD);
		$I->removeAppPath('e107_files/public/'.self::THUMB);
		$I->removeAppPath('e107_files/public/'.self::GUEST_UPLOAD);
		$I->removeAppPath($this->thumbs);
		$I->removeAppPath($this->dir.self::OUTSIDE);
		$I->removeAppPath($this->dir.self::UPLOAD);
		$I->removeAppPath($this->dir.self::GUEST_UPLOAD);
		$I->removeAppPath($this->dir.basename(self::AVATAR));
		$I->removeAppPath($this->dir.basename(self::DOWNLOAD));
		$I->dropForumProbe();
	}

	/**
	 * @return array posts that name a file the 1.0 forum did not store
	 */
	protected function postsNamingAnotherFile()
	{
		return array(
			array('file' => self::OUTSIDE, 'entry' => '[file=../../e107_files/public/../../'.self::OUTSIDE.']notes[/file]'),
			array('file' => self::OUTSIDE, 'entry' => '[file={e_FILE}public/../../'.self::OUTSIDE.']notes[/file]'),
			array('file' => self::OUTSIDE, 'entry' => '[img]{e_FILE}public/../../'.self::OUTSIDE.'[/img]'),
			array('file' => self::OUTSIDE, 'entry' => '[link=../../'.self::OUTSIDE.'][img]{e_FILE}public/'.self::THUMB.'[/img][/link]'),
			array('file' => self::OUTSIDE, 'entry' => '[lightbox=../../'.self::OUTSIDE.'][img]{e_FILE}public/'.self::THUMB.'[/img][/lightbox]'),
			array('file' => self::DOWNLOAD, 'entry' => '[file={e_FILE}public/'.basename(self::DOWNLOAD).']prices[/file]'),
			array('file' => self::AVATAR, 'entry' => '[img:width=60&height=45]{e_FILE}public/avatars/'.basename(self::AVATAR).'[/img]'),
		);
	}

	/**
	 * @dataProvider postsNamingAnotherFile
	 */
	public function aFileTheOldForumDidNotStoreStaysWhereItIs(AcceptanceTester $I, \Codeception\Example $post)
	{
		$id = $this->upgradeAttachmentsOf($I, $post['entry']);

		foreach (array($post['file'], 'e107_files/public/'.self::UPLOAD, 'e107_files/public/'.self::THUMB) as $file)
		{
			$I->amOnPage('/'.$file);
			$I->seeResponseCodeIs(200);
			$I->seeInSource(self::STAYED);
		}

		$I->seeInDatabase('e107_forum_post', array('post_id' => $id, 'post_entry' => $post['entry'], 'post_attachments' => null));
	}

	/**
	 * @return array posts of the old forum, with the file each one stored
	 */
	protected function postsOfTheOldForum()
	{
		return array(
			array('file' => self::UPLOAD, 'entry' => 'Before [file={e_FILE}public/'.self::UPLOAD.']notes[/file] after'),
			array('file' => self::GUEST_UPLOAD, 'entry' => 'Before [file=../../e107_files/public/'.self::GUEST_UPLOAD.']notes[/file] after'),
		);
	}

	/**
	 * @dataProvider postsOfTheOldForum
	 */
	public function anUploadOfTheOldForumIsMoved(AcceptanceTester $I, \Codeception\Example $post)
	{
		$id = $this->upgradeAttachmentsOf($I, $post['entry']);

		$I->amOnPage('/e107_files/public/'.$post['file']);
		$I->seeResponseCodeIs(404);
		$I->seeInDatabase('e107_forum_post', array('post_id' => $id, 'post_attachments like' => '%'.$post['file'].'%'));

		$I->amOnPage('/e107_plugins/forum/forum_viewtopic.php?id='.$id.'&dl=0');
		$I->seeInSource(self::STAYED);
	}

	public function anImageOfTheOldForumIsMovedWithItsSmallerCopy(AcceptanceTester $I)
	{
		$id = $this->upgradeAttachmentsOf($I, '[link={e_FILE}public/'.self::UPLOAD.'][img]{e_FILE}public/'.self::THUMB.'[/img][/link]');

		foreach (array(self::UPLOAD, self::THUMB) as $name)
		{
			$I->amOnPage('/e107_files/public/'.$name);
			$I->seeResponseCodeIs(404);
		}

		$I->seeInDatabase('e107_forum_post', array('post_id' => $id, 'post_attachments like' => '%'.self::UPLOAD.'%'));
	}

	/**
	 * @return array the smaller copy a post names, and whether its new folder is there
	 */
	protected function smallerCopiesThatCannotBeMoved()
	{
		return array(
			array('thumb' => '1230090820_2_FT0_deleted_.txt', 'folder' => true),
			array('thumb' => '../../'.self::OUTSIDE, 'folder' => true),
			array('thumb' => self::UPLOAD, 'folder' => true),
			array('thumb' => self::THUMB, 'folder' => false),
		);
	}

	/**
	 * The upgrade's next step deletes the attachments left in the old folder, so an image must not wait there for its smaller copy.
	 *
	 * @dataProvider smallerCopiesThatCannotBeMoved
	 */
	public function anImageOfTheOldForumIsMovedWithoutASmallerCopyThatCannotBe(AcceptanceTester $I, \Codeception\Example $post)
	{
		if(!$post['folder'])
		{
			$I->removeAppPath($this->thumbs);
		}

		$id = $this->upgradeAttachmentsOf($I, 'Before [link={e_FILE}public/'.self::UPLOAD.'][img]{e_FILE}public/'.$post['thumb'].'[/img][/link] after');

		$I->amOnPage('/e107_files/public/'.self::UPLOAD);
		$I->seeResponseCodeIs(404);
		$I->seeInDatabase('e107_forum_post', array('post_id' => $id, 'post_entry' => 'Before  after', 'post_attachments like' => '%'.self::UPLOAD.'%'));

		$I->amOnPage('/'.self::OUTSIDE);
		$I->seeResponseCodeIs(200);
		$I->seeInSource(self::STAYED);
	}

	/**
	 * Runs the upgrade's attachment step over one post, as its page does.
	 *
	 * @param AcceptanceTester $I
	 * @param string $entry
	 * @return int the post's id
	 */
	private function upgradeAttachmentsOf(AcceptanceTester $I, $entry)
	{
		$thread = $I->haveForumThread('Fixture upgraded topic', $this->ids['forumA'], 1);
		$id = $I->haveForumPost($entry, $thread, $this->ids['forumA'], 1);

		$I->loginAsAdmin();
		$token = $I->grabForumToken('/e107_plugins/forum/forum.php');
		$I->amOnPage(self::UPDATE.'?reset=10&e-token='.$token);
		$I->seeInSource('Begin attachment migration');
		$I->amOnPage(self::UPDATE.'?ajax_used=1&mode=10&e-token='.$token);
		$I->seeInSource('100');

		return $id;
	}
}
