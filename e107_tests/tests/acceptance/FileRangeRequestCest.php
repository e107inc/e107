<?php

/**
 * What request.php answers to a request for part of a media file.
 */
class FileRangeRequestCest
{
	const FILE = 'e107_plugins/page/rangemediafile.txt';

	public function aFileIsSentFromAnOffsetInsideItAndWholeOtherwise(AcceptanceTester $I)
	{
		$I->writeAppFile(self::FILE, 'sent');
		$id = $I->haveInDatabase('e107_core_media', array(
			'media_name' => 'rangemediafile.txt',
			'media_category' => '_common_file',
			'media_url' => '{e_PLUGIN}page/rangemediafile.txt',
			'media_type' => 'text/plain',
			'media_usedby' => '',
			'media_tags' => '',
			'media_userclass' => '0',
		));
		$I->resetAllCookies();

		$bodies = array(
			'bytes=1-' => 'ent',
			'BYTES=1-' => 'ent',
			'bytes=4-' => 'sent',
			'bytes=-20000000' => 'sent',
			'bytes=99999999999999999999-' => 'sent',
			'bytes=' => 'sent',
		);
		foreach($bodies as $range => $body)
		{
			$I->comment($range);
			$I->haveHttpHeader('Range', $range);
			$I->amOnPage('/request.php?file='.$id);

			$I->assertSame($body, $I->grabPageSource());
			$I->assertSame((string) strlen($body), $I->grabHttpHeader('Content-Length'));
		}
	}
}
