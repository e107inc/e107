<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Drives e107_admin/upload.php in a booted child as the CLI main admin; e_QUERY is fixed at boot, so the query string goes in through the environment.
 *
 * @see https://github.com/e107inc/e107/issues/6385
 */
class uploadAdminTest extends \Test\Unit
{
	/** An owner no plugin registers an e_upload handler under. */
	const ORPHAN_OWNER = 'uploadAdminTestGone';

	/** An owner whose e_upload handler takes an upload into the upload table, as download's takes one into its own. */
	const HANDLED_OWNER = 'uploadAdminTestHandled';

	/** The name the handled owner gives the record it makes of an upload. */
	const TAKEN = 'uploadAdminTestTaken';

	/** An owner whose e_upload handler the category cases write into the app. */
	const GROUPED_OWNER = 'uploadAdminTestOwner';

	/** A second registered owner, for a category chosen across owners. */
	const OTHER_OWNER = 'uploadAdminTestOther';

	/** An owner carrying markup, which a submission can put there. */
	const MARKUP_OWNER = '<script>uploadOwnerXss()</script>';

	/** The same owner entity-encoded, as a stored row can already hold it. */
	const ENCODED_OWNER = '&lt;script&gt;uploadOwnerXss()&lt;/script&gt;';

	const FILE = 'uploadAdminTest.zip';

	/** A file beside the upload folder, which an upload's stored name can climb to. */
	const OUTSIDE = 'uploadAdminTestOutside.zip';

	/** A second file beside the upload folder, for the preview image's name. */
	const OUTSIDE_IMAGE = 'uploadAdminTestOutside.png';

	/** A preview image in the upload folder. */
	const IMAGE = 'uploadAdminTest.png';

	/** @var int */
	private $uploadId = 0;

	protected function _before()
	{
		\Test\CoreTable::create('admin_history');
		$this->writeAppFile(e_UPLOAD.self::FILE, 'uploadAdminTest');

		$this->uploadId = (int) e107::getDb()->createQueryBuilder()->insert('upload')->insertGetId(array(
			'upload_datestamp'   => time(),
			'upload_name'        => 'uploadAdminTest',
			'upload_file'        => self::FILE,
			'upload_description' => '',
			'upload_active'      => 0,
			'upload_category'    => 1,
			'upload_owner'       => self::ORPHAN_OWNER,
		));

		self::assertGreaterThan(0, $this->uploadId, 'the upload row was not seeded');
	}

	protected function _after()
	{
		putenv('QUERY_STRING');
		putenv('HTTP_X_REQUESTED_WITH');

		$db = e107::getDb();
		$db->createQueryBuilder()->delete('upload')->where('upload_id', $this->uploadId)->execute();
		$db->createQueryBuilder()->delete('upload')->where('upload_name', self::TAKEN)->execute();

		foreach($db->createQueryBuilder()->select('media_url')->from('core_media')->whereLike('media_caption', 'uploadAdminTest%')->fetchAll() as $imported)
		{
			unlink(e107::getParser()->replaceConstants($imported['media_url']));
		}
		$db->createQueryBuilder()->delete('core_media')->whereLike('media_caption', 'uploadAdminTest%')->execute();

		\Test\CoreTable::drop('admin_history');
	}

	public function testTheListShowsAnUploadWhoseOwnerIsGoneWithoutWarnings()
	{
		$page = $this->runPage('mode=main&action=list', '');

		self::assertStringContainsString('uploadAdminTest', $page, "the list never reached the seeded row:\n".$page);
		self::assertDoesNotMatchRegularExpression('/(Undefined (array key|index)|foreach\(\))[^\n]*upload\.php/i', $page,
			"a category whose owner registers no categories has nothing to look up:\n".$page);
	}

	public function testBatchAcceptLeavesAnUploadWhoseOwnerIsGonePending()
	{
		$page = $this->acceptFromTheList('');

		$this->assertStillPending(self::ORPHAN_OWNER);
		$this->assertTheOwnerIsNamed($page, self::ORPHAN_OWNER);
	}

	/**
	 * Uploads from before owners were recorded are download's, so with no download handler registered the refusal names it.
	 */
	public function testBatchAcceptTakesAnUploadWithNoOwnerAsDownloads()
	{
		$this->storeOwner('');

		$page = $this->acceptFromTheList("e107::getConfig()->set('e_upload_list', array()); ");

		$this->assertStillPending('');
		$this->assertTheOwnerIsNamed($page, 'download');
	}

	/**
	 * The handled owner's table is the upload table itself, so the record it makes of the upload is a second upload row.
	 */
	public function testBatchAcceptHandsAnUploadToAnOwnerWithAHandler()
	{
		$this->haveHandledOwner();

		$page = $this->acceptFromTheList($this->registeringTheHandledOwner());

		$taken = e107::getDb()->createQueryBuilder()->select('upload_id')->from('upload')->where('upload_name', self::TAKEN)->fetchRow();

		self::assertSame(1, (int) $this->storedRow()['upload_active'], "an upload its owner's handler takes in is accepted:\n".$page);
		self::assertNotEmpty($taken, "the owner's handler was never given the upload:\n".$page);
		self::assertStringContainsString(self::TAKEN.'-'.$taken['upload_id'], $page, 'the administrator is linked to the record the upload became');
	}

	/**
	 * Posts what an edit form rendered before the owner's plugin was uninstalled posts, on a site that has download installed.
	 */
	public function testSavingTheEditFormAsAcceptedLeavesAnUploadWhoseOwnerIsGonePending()
	{
		$page = $this->runPage('mode=main&action=edit&id='.$this->uploadId,
			"\$installed = (array) e107::getConfig()->get('plug_installed'); \$installed['download'] = '1.0'; e107::getConfig()->set('plug_installed', \$installed); "
			."\$_POST = array('etrigger_submit' => 'update', '__after_submit_action' => 'edit', 'upload_name' => 'uploadAdminTest', "
			."'upload_file' => '".self::FILE."', 'upload_category' => '".self::ORPHAN_OWNER."__1', 'upload_active' => 1); ");

		$this->assertStillPending(self::ORPHAN_OWNER);
		$this->assertTheOwnerIsNamed($page, self::ORPHAN_OWNER);
	}

	/**
	 * An inline edit posts the one field it changed.
	 */
	public function testRenamingAnUploadInlineKeepsItsCategoryAndOwner()
	{
		putenv('HTTP_X_REQUESTED_WITH=XMLHttpRequest');

		$page = $this->runPage('mode=main&action=inline&id='.$this->uploadId,
			"\$_POST = array('name' => 'upload_name', 'value' => 'uploadAdminTestRenamed', 'pk' => ".$this->uploadId.", 'token' => password_hash(session_id(), PASSWORD_DEFAULT)); ");

		$row = $this->storedRow();

		self::assertSame('uploadAdminTestRenamed', $row['upload_name'], "the inline edit never saved:\n".$page);
		self::assertSame(1, (int) $row['upload_category'], 'renaming an upload must not change its category');
		self::assertSame(self::ORPHAN_OWNER, $row['upload_owner'], 'renaming an upload must not change its owner');
	}

	/**
	 * An owner's categories come in groups, as download's do under their parents, and the list has to find one in any group, not only the last.
	 */
	public function testTheListNamesACategoryFromAnyGroupOfItsOwner()
	{
		$page = $this->runPage('mode=main&action=list', $this->haveGroupedOwner(1));

		self::assertStringContainsString('uploadAdminTestFirstCategory', $page,
			"the upload's category is in the first of its owner's groups:\n".$page);
	}

	public function testTheEditFormPreselectsTheUploadsCategory()
	{
		$page = $this->runPage('mode=main&action=edit&id='.$this->uploadId, $this->haveGroupedOwner(2));

		$this->assertPreselected($page, self::GROUPED_OWNER.'__2');
	}

	/**
	 * The title is left empty so the save fails and the form comes back with what was posted.
	 */
	public function testAFailedSaveKeepsAnotherOwnersCategoryPreselected()
	{
		$page = $this->runPage('mode=main&action=edit&id='.$this->uploadId, $this->haveGroupedOwner(2)
			."\$_POST = array('etrigger_submit' => 'update', '__after_submit_action' => 'edit', 'upload_name' => '', "
			."'upload_file' => '".self::FILE."', 'upload_category' => '".self::OTHER_OWNER."__7', 'upload_active' => 0); ");

		self::assertSame('uploadAdminTest', $this->storedRow()['upload_name'], "the save was meant to fail:\n".$page);
		$this->assertPreselected($page, self::OTHER_OWNER.'__7');
	}

	public function testDeletingAnUploadRemovesItsFile()
	{
		$page = $this->deleteFromTheList();

		self::assertFileDoesNotExist(e_UPLOAD.self::FILE, "deleting an upload removes the file it stored:\n".$page);
	}

	public function testDeletingAnUploadNamedOutsideTheUploadFolderLeavesThoseFiles()
	{
		$this->storeNames('../'.self::OUTSIDE, '../'.self::OUTSIDE_IMAGE);

		$page = $this->deleteFromTheList();

		self::assertFileExists($this->besideUploads(self::OUTSIDE), "the upload's file name points outside the upload folder:\n".$page);
		self::assertFileExists($this->besideUploads(self::OUTSIDE_IMAGE), "the upload's image name points outside the upload folder:\n".$page);
	}

	public function testAcceptingAnUploadNamedOutsideTheUploadFolderLeavesTheFileWhereItIs()
	{
		$this->haveHandledOwner();
		$this->storeNames('../'.self::OUTSIDE, '../'.self::OUTSIDE_IMAGE);

		$page = $this->acceptFromTheList($this->registeringTheHandledOwner());

		self::assertFileExists($this->besideUploads(self::OUTSIDE), "accepting must not take in a file from outside the upload folder:\n".$page);
		self::assertFileExists($this->besideUploads(self::OUTSIDE_IMAGE), "accepting must not take in an image from outside the upload folder:\n".$page);
		self::assertSame(0, (int) $this->storedRow()['upload_active'], 'an upload whose file is not in the upload folder stays pending');
	}

	public function testAcceptingAnUploadWhosePreviewIsNamedOutsideTheUploadFolderLeavesThatImageWhereItIs()
	{
		$this->haveHandledOwner();
		$this->storeNames(self::FILE, '../'.self::OUTSIDE_IMAGE);

		$page = $this->acceptFromTheList($this->registeringTheHandledOwner());

		self::assertFileExists($this->besideUploads(self::OUTSIDE_IMAGE), "accepting must not take in an image from outside the upload folder:\n".$page);
		self::assertFileDoesNotExist(e_UPLOAD.self::FILE, "the upload's own file is taken in as before:\n".$page);
	}

	public function testAcceptingAnUploadTakesInItsPreviewFromTheUploadFolder()
	{
		$this->writeAppFile(e_UPLOAD.self::IMAGE, 'uploadAdminTest');
		$this->haveHandledOwner();
		$this->storeNames(self::FILE, self::IMAGE);

		$page = $this->acceptFromTheList($this->registeringTheHandledOwner());

		self::assertFileDoesNotExist(e_UPLOAD.self::IMAGE, "the preview in the upload folder is taken in:\n".$page);
		self::assertSame(1, (int) $this->storedRow()['upload_active'], "an upload whose files are in the upload folder is accepted:\n".$page);
	}

	public function testTheListPrintsAnOwnerCarryingMarkupAsText()
	{
		$this->storeOwner(self::MARKUP_OWNER);

		$page = $this->runPage('mode=main&action=list', '');

		$this->assertTheOwnerIsText($page);
		self::assertStringContainsString('&lt;script&gt;uploadOwnerXss', $page, "the owner still has to be readable in the list:\n".$page);
	}

	public function testTheEditFormPrintsAnOwnerCarryingMarkupAsText()
	{
		$this->storeOwner(self::MARKUP_OWNER);

		$this->assertTheOwnerIsText($this->runPage('mode=main&action=edit&id='.$this->uploadId, ''));
	}

	/**
	 * {@see e_form::renderElement()} decodes a read-only value's entities before printing it, so an encoded row is markup again by then.
	 */
	public function testTheEditFormPrintsAnEncodedOwnerAsText()
	{
		$this->storeOwner(self::ENCODED_OWNER);

		$this->assertTheOwnerIsText($this->runPage('mode=main&action=edit&id='.$this->uploadId, ''));
	}

	/**
	 * @param string $owner
	 */
	private function storeOwner($owner)
	{
		$changed = e107::getDb()->createQueryBuilder()->update('upload')->set('upload_owner', $owner)
			->where('upload_id', $this->uploadId)->execute();

		self::assertNotEmpty($changed, 'the owner was not stored');
	}

	/**
	 * Gives the seeded upload the handled owner, whose handler takes it into the upload table.
	 */
	private function haveHandledOwner()
	{
		$this->writeOwner(self::HANDLED_OWNER, array(
			'config' => array('table' => 'upload', 'url' => self::TAKEN.'-{ID}'),
			'insert' => array('upload_name' => self::TAKEN, 'upload_file' => self::FILE, 'upload_description' => ''),
		));
		$this->storeOwner(self::HANDLED_OWNER);
	}

	/**
	 * @return string PHP that registers the handled owner's handler, run before the page
	 */
	private function registeringTheHandledOwner()
	{
		return "e107::getConfig()->set('e_upload_list', array('".self::HANDLED_OWNER."' => '".self::HANDLED_OWNER."')); ";
	}

	/**
	 * Points the seeded upload at $file and $image, and writes both beside the upload folder.
	 *
	 * @param string $file upload_file as stored
	 * @param string $image upload_ss as stored
	 */
	private function storeNames($file, $image)
	{
		$this->writeAppFile($this->besideUploads(self::OUTSIDE), 'uploadAdminTestOutside');
		$this->writeAppFile($this->besideUploads(self::OUTSIDE_IMAGE), 'uploadAdminTestOutside');

		$changed = e107::getDb()->createQueryBuilder()->update('upload')
			->set('upload_file', $file)
			->set('upload_ss', $image)
			->where('upload_id', $this->uploadId)->execute();

		self::assertNotEmpty($changed, 'the names were not stored');
	}

	/**
	 * @param string $name
	 * @return string the path of $name in the folder that holds the upload folder
	 */
	private function besideUploads($name)
	{
		return dirname(rtrim(e_UPLOAD, '/')).'/'.$name;
	}

	/**
	 * Deletes the seeded upload from the list.
	 *
	 * @return string
	 */
	private function deleteFromTheList()
	{
		$page = $this->runPage('mode=main&action=list',
			"\$_POST = array('etrigger_delete' => array(".$this->uploadId." => ".$this->uploadId."), 'etrigger_delete_confirm' => 1); ");

		self::assertEmpty($this->storedRow(), "the list never deleted the seeded upload:\n".$page);

		return $page;
	}

	/**
	 * @param string $page
	 */
	private function assertTheOwnerIsText($page)
	{
		self::assertStringContainsString('uploadAdminTest', $page, "the page never reached the seeded upload:\n".$page);
		self::assertStringNotContainsString('<script>uploadOwnerXss', $page, "an upload's owner must not reach the page as markup:\n".$page);
	}

	/**
	 * Gives the seeded upload an owner with two groups of categories, puts it in category $category, and adds a second owner.
	 *
	 * @param int $category
	 * @return string PHP that registers both owners' e_upload handlers in the child
	 */
	private function haveGroupedOwner($category)
	{
		$this->writeOwner(self::GROUPED_OWNER, array('category' => array(
			'First group'  => array(self::GROUPED_OWNER.'__1' => 'uploadAdminTestFirstCategory'),
			'Second group' => array(self::GROUPED_OWNER.'__2' => 'uploadAdminTestSecondCategory'),
		)));
		$this->writeOwner(self::OTHER_OWNER, array('category' => array(self::OTHER_OWNER.'__7' => 'uploadAdminTestOtherCategory')));

		e107::getDb()->createQueryBuilder()->update('upload')
			->set('upload_owner', self::GROUPED_OWNER)
			->set('upload_category', (int) $category)
			->where('upload_id', $this->uploadId)->execute();

		return "e107::getConfig()->set('e_upload_list', array('".self::GROUPED_OWNER."' => '".self::GROUPED_OWNER."', '".self::OTHER_OWNER."' => '".self::OTHER_OWNER."')); ";
	}

	/**
	 * @param string $page
	 * @param string $key the option's owner__id value
	 */
	private function assertPreselected($page, $key)
	{
		self::assertMatchesRegularExpression("#<option value=['\"]".$key."['\"][^>]*selected#", $page,
			"saving the form as it comes back has to keep the upload in that category:\n".$page);
	}

	/**
	 * Writes an e_upload handler for $owner into the app, one method per key of $returns returning that key's value.
	 *
	 * @param string $owner
	 * @param array $returns
	 */
	private function writeOwner($owner, $returns)
	{
		$class = "<?php\nclass ".$owner."_upload\n{\n";
		foreach($returns as $method => $return)
		{
			$class .= "\tfunction ".$method."()\n\t{\n\t\treturn ".var_export($return, true).";\n\t}\n";
		}

		$this->writeAppFile('e107_plugins/'.$owner.'/e_upload.php', $class."}\n");
	}

	/**
	 * Loads the admin upload page as the main admin and returns what it wrote.
	 *
	 * @param string $query the page's query string
	 * @param string $seed PHP run after boot and before the page is loaded
	 * @return string
	 */
	private function runPage($query, $seed)
	{
		putenv('QUERY_STRING='.$query);

		$php = "register_shutdown_function(function() { while(ob_get_level() > 0) { @ob_end_flush(); } }); ";
		$php .= $seed;
		$php .= "require '".addslashes(APP_PATH)."/e107_admin/upload.php'; ";

		list($output, $status) = $this->runInBootedCli($php);
		$page = implode("\n", $output);

		self::assertSame(0, $status, "the page died:\n".$page);
		self::assertStringNotContainsString('Fatal error', $page, "the page died:\n".$page);

		return $page;
	}

	/**
	 * Ticks the seeded upload in the list and applies the batch Accept.
	 *
	 * @param string $seed PHP run after boot and before the page is loaded
	 * @return string
	 */
	private function acceptFromTheList($seed)
	{
		return $this->runPage('mode=main&action=list',
			$seed."\$_POST = array('e__execute_batch' => 1, 'etrigger_batch' => 'upload_active', 'e-multiselect' => array(".$this->uploadId.")); ");
	}

	/**
	 * @param string $page
	 * @param string $owner
	 */
	private function assertTheOwnerIsNamed($page, $owner)
	{
		self::assertMatchesRegularExpression("#<div class='s-message-item'>[^<]*\\b".$owner."\\b[^<]*</div>#", $page,
			"the administrator has to be told which owner stopped the upload:\n".$page);
	}

	/**
	 * @param string $owner
	 */
	private function assertStillPending($owner)
	{
		$row = $this->storedRow();

		self::assertSame(0, (int) $row['upload_active'], 'an upload no handler can take in must stay pending');
		self::assertSame($owner, $row['upload_owner'], 'the upload must keep its owner');
		self::assertFileExists(e_UPLOAD.self::FILE, 'the upload must not have been moved anywhere');
	}

	/**
	 * @return array
	 */
	private function storedRow()
	{
		return e107::getDb()->createQueryBuilder()->select('upload_name', 'upload_active', 'upload_category', 'upload_owner')
			->from('upload')->where('upload_id', $this->uploadId)->fetchRow();
	}
}
