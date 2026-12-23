<?php

/**
 * A text that is changed in an admin list is stored as the edit form stores it.
 */
class AdminListTextCest
{
	/**
	 * @example ["5&quot; x 7&quot; &amp; more"]
	 * @example ["It&#039;s open"]
	 * @example ["Tea &amp; biscuits"]
	 * @example ["10%ab 50 Euro"]
	 */
	public function aWordAddedToATextLeavesTheRestAsItWas(AcceptanceTester $I, \Codeception\Example $example)
	{
		$id = $I->haveInDatabase('e107_news', array(
			'news_title'            => $example[0],
			'news_sef'              => 'admin-list-text',
			'news_body'             => '',
			'news_extended'         => '',
			'news_meta_keywords'    => '',
			'news_meta_description' => '',
			'news_datestamp'        => time() + 3600,
			'news_author'           => 1,
			'news_category'         => 1,
			'news_summary'          => '',
			'news_thumbnail'        => '',
		));
		$link = 'a[data-name=news_title][data-pk="'.$id.'"]';

		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/newspost.php?mode=main&action=list');

		$url = parse_url($I->grabAttributeFrom($link, 'data-url'));
		$I->sendAjaxPostRequest($url['path'].'?'.$url['query'], array(
			'name'    => 'news_title',
			'value'   => $I->grabAttributeFrom($link, 'data-value').' today',
			'pk'      => $id,
			'token'   => $I->grabAttributeFrom($link, 'data-token'),
			'e-token' => $I->grabValueFrom('input[name="e-token"]'),
		));

		$I->seeResponseCodeIs(200);
		$I->seeInDatabase('e107_news', array('news_id' => $id, 'news_title' => $example[0].' today'));
	}
}
