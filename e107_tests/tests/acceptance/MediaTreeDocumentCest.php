<?php

/** How the media tree serves a document an administrator uploads, which a browser would otherwise run script in. */
class MediaTreeDocumentCest
{
	const ENDPOINT = '/e107_web/js/plupload/upload.php';

	/** A page a news administrator may open, for the session's token. */
	const NEWS_ROUTE = '/e107_admin/newspost.php';

	/** The name every file this Cest uploads starts with. */
	const NAME = 'mmdocument';

	/** @var int the news administrator who uploads */
	private $admin;

	/** The file types the site allows an administrator, where it reads them. */
	const FILE_TYPES = '<?xml version="1.0" encoding="utf-8"?><e107Filetypes><class name="admin" type="xml,pdf,svg" maxupload="1M" /></e107Filetypes>';

	public function _before(AcceptanceTester $I)
	{
		$I->writeAppFile('e107_system/'.\Helper\Acceptance::INSTALL_SITE_PATH.'/filetypes.xml', self::FILE_TYPES);
		$this->admin = $I->loginAsDelegatedAdmin('mmdocument_h_admin', 'H.');
	}

	public function anXmlDocumentIsServedAsText(AcceptanceTester $I)
	{
		$I->wantTo('Serve an XML document a news administrator uploads as text, in a sandbox');

		$I->amOnPage($this->upload($I, self::NAME.'.xml', '<?xml version="1.0" encoding="utf-8"?><note>'.self::NAME.'</note>'));

		$I->seeResponseCodeIs(200);
		$I->seeInSource(self::NAME);
		$I->assertStringStartsWith('text/plain', $I->grabHttpHeader('Content-Type'));
		$I->seeHttpHeader('Content-Security-Policy', 'sandbox');
		$I->seeHttpHeader('X-Content-Type-Options', 'nosniff');
	}

	public function anSvgIsServedAsAnImageInASandbox(AcceptanceTester $I)
	{
		$I->wantTo('Serve an SVG in the media tree as an image, in a sandbox');

		$I->amOnPage($this->seed($I, self::NAME.'.svg', '<svg xmlns="http://www.w3.org/2000/svg"><title>'.self::NAME.'</title></svg>'));

		$I->seeResponseCodeIs(200);
		$I->assertStringStartsWith('image/svg+xml', $I->grabHttpHeader('Content-Type'));
		$I->seeHttpHeader('Content-Security-Policy', 'sandbox');
		$I->seeHttpHeader('X-Content-Type-Options', 'nosniff');
	}

	public function aDocumentBehindAnExtensionTheServerDoesNotMapOpensInASandbox(AcceptanceTester $I)
	{
		$I->wantTo('Sandbox an SVG whose last extension the server has no type for');

		$I->amOnPage($this->seed($I, self::NAME.'.svg.mpa', '<svg xmlns="http://www.w3.org/2000/svg"><title>'.self::NAME.'</title></svg>'));

		$I->seeResponseCodeIs(200);
		$I->seeHttpHeader('Content-Security-Policy', 'sandbox');
		$I->seeHttpHeader('X-Content-Type-Options', 'nosniff');
	}

	public function aPdfWithADocumentExtensionInItsNameIsNotSandboxed(AcceptanceTester $I)
	{
		$I->wantTo('Serve a PDF outside the sandbox when an earlier extension in its name is a document one');

		$I->amOnPage($this->seed($I, self::NAME.'.html.pdf', '%PDF-1.4 '.self::NAME));

		$I->seeResponseCodeIs(200);
		$I->seeHttpHeader('Content-Type', 'application/pdf');
		$I->assertEmpty($I->grabHttpHeader('Content-Security-Policy'));
	}

	public function aPdfIsStillServedAsItself(AcceptanceTester $I)
	{
		$I->wantTo('Serve a PDF a news administrator uploads as a PDF, outside the sandbox a PDF viewer cannot open in');

		$I->amOnPage($this->upload($I, self::NAME.'.pdf', '%PDF-1.4 '.self::NAME));

		$I->seeResponseCodeIs(200);
		$I->seeHttpHeader('Content-Type', 'application/pdf');
		$I->seeHttpHeader('X-Content-Type-Options', 'nosniff');
		$I->assertEmpty($I->grabHttpHeader('Content-Security-Policy'));
	}

	/** Write $bytes as $name into the media tree's files folder, and return the path it is served at. */
	private function seed(AcceptanceTester $I, $name, $bytes)
	{
		$path = 'e107_media/'.\Helper\Acceptance::INSTALL_SITE_PATH.'/files/'.$name;
		$I->writeAppFile($path, $bytes);

		return '/'.$path;
	}

	/** Upload $bytes as $name into the files category through the drop zone's endpoint, and return the path the media tree serves it at. */
	private function upload(AcceptanceTester $I, $name, $bytes)
	{
		$file = tempnam(sys_get_temp_dir(), self::NAME);
		file_put_contents($file, $bytes);

		$I->sendPostRequestWithFiles(self::ENDPOINT, array(
			'name'    => $name,
			'for'     => '_common_file',
			'e-token' => $I->grabFreshAdminToken(self::NEWS_ROUTE),
		), array('file' => array(
			'name'     => $name,
			'type'     => 'application/octet-stream',
			'error'    => UPLOAD_ERR_OK,
			'size'     => strlen($bytes),
			'tmp_name' => $file,
		)));

		unlink($file);

		$answer = json_decode($I->grabPageSource(), true);
		$I->assertTrue(isset($answer['result']) && is_string($answer['result']), 'The upload was refused: '.$I->grabPageSource());

		$I->seeInDatabase('e107_core_media', array('media_url' => $answer['result'], 'media_author' => $this->admin));

		$media = '/e107_media/'.\Helper\Acceptance::INSTALL_SITE_PATH.'/';

		return str_replace(array('{e_MEDIA_FILE}', '{e_MEDIA_IMAGE}'), array($media.'files/', $media.'images/'), $answer['result']);
	}
}
