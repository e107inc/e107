<?php

/**
 * A ban's expiry date can be changed in the ban list itself, whatever the ban's address looks like.
 */
class BanlistInlineExpiryCest
{
	const REASON = 'BanlistInlineExpiryCest';

	const LIST_PAGE = '/e107_admin/banlist.php?mode=main&action=list';

	public function _after(AcceptanceTester $I)
	{
		$I->getDbModule()->_getDbh()->prepare('DELETE FROM e107_banlist WHERE banlist_reason = ?')->execute(array(self::REASON));
	}

	/**
	 * @example ["0000:0000:0000:0000:0000:ffff:c612:4748"]
	 * @example ["*@Banlist-Expiry.example"]
	 * @example ["[mail]"]
	 */
	public function anExpiryChosenInTheListIsStored(AcceptanceTester $I, \Codeception\Example $example)
	{
		$id = $this->haveBan($I, $example[0], 0);
		$link = '#row-'.$id.' a[data-name=banlist_banexpires]';
		$expiry = time() + 7200;

		$I->loginAsAdmin();
		$I->amOnPage(self::LIST_PAGE);
		$I->assertSame((string) $id, $I->grabAttributeFrom($link, 'data-pk'));

		$url = parse_url($I->grabAttributeFrom($link, 'data-url'));
		$I->sendAjaxPostRequest($url['path'].'?'.$url['query'], array(
			'name'    => 'banlist_banexpires',
			'value'   => $expiry,
			'pk'      => $id,
			'token'   => $I->grabAttributeFrom($link, 'data-token'),
			'e-token' => $I->grabValueFrom('input[name="e-token"]'),
		));

		$I->seeResponseCodeIs(200);
		$I->seeInDatabase('e107_banlist', array('banlist_id' => $id, 'banlist_ip' => $example[0], 'banlist_banexpires' => $expiry));
	}

	public function theExpiryABanHasIsAmongTheChoices(AcceptanceTester $I)
	{
		$expiry = time() - 86400;
		$id = $this->haveBan($I, '*@Banlist-Expiry.example', $expiry);
		$link = '#row-'.$id.' a[data-name=banlist_banexpires]';

		$I->loginAsAdmin();
		$I->amOnPage(self::LIST_PAGE);

		$choices = json_decode($I->grabAttributeFrom($link, 'data-source'), true);
		$I->assertSame((string) $expiry, $I->grabAttributeFrom($link, 'data-value'));
		$I->assertContains($expiry, array_column($choices, 'value'));
	}

	private function haveBan(AcceptanceTester $I, $address, $expires)
	{
		return $I->haveInDatabase('e107_banlist', array(
			'banlist_ip'         => $address,
			'banlist_bantype'    => -1,
			'banlist_datestamp'  => time() + 3600,
			'banlist_banexpires' => $expires,
			'banlist_admin'      => 1,
			'banlist_reason'     => self::REASON,
			'banlist_notes'      => '',
		));
	}
}
