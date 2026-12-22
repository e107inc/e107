<?php

/**
 * Clicking a picture in the Media Manager's picture list hands the form that picture's address as it was typed.
 *
 * @see e_media::mediaSelect()
 */
class MediaPickerPictureAddressCest
{
	const ADDRESS = "https://media.example.org/it's here.jpg?a=1&b=2";

	const STORED = 'https://media.example.org/it&#039;s here.jpg?a=1&amp;b=2';

	public function theFormGetsTheAddressAsTyped(AcceptanceTester $I)
	{
		$id = $I->haveInDatabase('e107_core_media', array(
			'media_type'        => 'image/jpeg',
			'media_name'        => 'picture with an apostrophe',
			'media_caption'     => '',
			'media_description' => '',
			'media_category'    => 'news',
			'media_datestamp'   => time() + 86400,
			'media_author'      => 1,
			'media_url'         => self::STORED,
			'media_size'        => 100,
			'media_dimensions'  => '100 x 100',
			'media_userclass'   => '0',
			'media_usedby'      => '',
			'media_tags'        => '',
		));

		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/image.php?mode=main&action=nav&for=news&tagid=picture');

		$script = $I->grabAttributeFrom("a[data-id='".$id."']", 'onclick');

		$I->assertSame(1, preg_match('/^parent\.document\.getElementById\("picture"\)\.value = ("[^"]*");\s*parent\.document\.getElementById\("picture_prev"\)\.src = ("[^"]*");\s*return false;$/', trim($script), $strings), $script);
		$I->assertSame(self::ADDRESS, json_decode($strings[1]));
		$I->assertSame(html_entity_decode($I->grabAttributeFrom("a[data-id='".$id."']", 'data-preview'), ENT_QUOTES, 'UTF-8'), json_decode($strings[2]));
	}
}
