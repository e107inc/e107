<?php

/** Which Media Manager routes image.php's gate relaxes, and for whom. */
class MediaManagerRouteGateCest
{
	const LIST_ROUTE = '/e107_admin/image.php?mode=main&action=grid';

	/** The dialog's action as $_GET reads it, and the list's once the dispatcher decodes the query again. */
	const ENCODED_LIST_ROUTE = '/e107_admin/image.php?mode=main&action=dialog&then=%26action%3Dgrid';

	/** The dialog's action, in the mode whose controller has no dialog page. */
	const CATEGORY_DIALOG_ROUTE = '/e107_admin/image.php?mode=cat&action=dialog';

	/** The dialog's action, which has no page of its own when asked for over AJAX. */
	const AJAX_DIALOG_ROUTE = '/e107_admin/image.php?mode=main&action=dialog';

	/** The YouTube search's action. */
	const YOUTUBE_ROUTE = '/e107_admin/image.php?mode=main&action=youtube';

	/** The picker dialog, whose upload tab carries the session's token for an administrator holding A1. */
	const DIALOG_ROUTE = '/e107_admin/image.php?mode=main&action=dialog&for=news&tagid=news_thumbnail&iframe=1';

	/** A page a news administrator may open, for the session's token. */
	const NEWS_ROUTE = '/e107_admin/newspost.php';

	/** The seeded image's name, which the media list prints. */
	const MEDIA_NAME = 'mmgatemedia';

	/** A YouTube video code, which the search answers without asking YouTube. */
	const YOUTUBE_CODE = 'mmgatevideo';

	public function aNewsAdministratorCannotDeleteMediaThroughAQueryTheDispatcherDecodesAgain(AcceptanceTester $I)
	{
		$I->wantTo('Refuse a media delete to a news administrator who names the dialog to the gate and the list to the dispatcher');

		$media = $this->haveMedia($I);

		$I->loginAsDelegatedAdmin('mmgate_h_admin', 'H.');
		$this->postDelete($I, self::ENCODED_LIST_ROUTE, $media, self::NEWS_ROUTE);

		$I->seeInDatabase('e107_core_media', array('media_id' => $media));
	}

	public function aNewsAdministratorCannotDeleteACategoryThroughTheDialogActionOfAnotherMode(AcceptanceTester $I)
	{
		$I->wantTo('Refuse a media category delete to a news administrator who asks the categories for the dialog');

		$category = $I->haveMediaCategory(array(
			'media_cat_owner'    => 'mmgate',
			'media_cat_category' => 'mmgate_image_1',
			'media_cat_title'    => 'mmgate category',
			'media_cat_sef'      => 'mmgate-category',
		));

		$I->loginAsDelegatedAdmin('mmgate_h_admin', 'H.');
		$this->postDelete($I, self::CATEGORY_DIALOG_ROUTE, $category, self::NEWS_ROUTE);

		$I->seeInDatabase('e107_core_media_cat', array('media_cat_id' => $category));
	}

	public function aNewsAdministratorCannotListMediaThroughTheDialogOverAjax(AcceptanceTester $I)
	{
		$I->wantTo('Refuse the media list to a news administrator who asks for the dialog over AJAX');

		$this->haveMedia($I);

		$I->loginAsDelegatedAdmin('mmgate_h_admin', 'H.');
		$I->sendAjaxGetRequest(self::AJAX_DIALOG_ROUTE);

		$I->dontSeeInSource(self::MEDIA_NAME);
	}

	public function anUploadAdministratorCannotDeleteMediaThroughTheYoutubeActionWithoutASearch(AcceptanceTester $I)
	{
		$I->wantTo('Refuse a media delete to an administrator holding only A1 who asks for the YouTube search without a search');

		$media = $this->haveMedia($I);

		$I->loginAsDelegatedAdmin('mmgate_a1_admin', 'A1.');
		$this->postDelete($I, self::YOUTUBE_ROUTE, $media, self::DIALOG_ROUTE);

		$I->seeInDatabase('e107_core_media', array('media_id' => $media));
	}

	public function aMediaAdministratorStillDeletesFromTheList(AcceptanceTester $I)
	{
		$I->wantTo('Let an administrator holding A delete from the Media Manager list');

		$media = $this->haveMedia($I);

		$I->loginAsDelegatedAdmin('mmgate_a_admin', 'A.');
		$this->postDelete($I, self::LIST_ROUTE, $media, self::LIST_ROUTE);

		$I->dontSeeInDatabase('e107_core_media', array('media_id' => $media));
	}

	public function aNewsAdministratorStillSearchesYoutubeFromTheDialog(AcceptanceTester $I)
	{
		$I->wantTo('Answer the dialog\'s YouTube search for an administrator who may open the dialog');

		$I->loginAsDelegatedAdmin('mmgate_h_admin', 'H.');
		$I->sendAjaxGetRequest(self::YOUTUBE_ROUTE.'&iframe=1&from=0&search='.rawurlencode('v='.self::YOUTUBE_CODE));

		$I->seeResponseCodeIs(200);
		$I->seeInSource('i.ytimg.com/vi/'.self::YOUTUBE_CODE.'/mqdefault.jpg');
	}

	/**
	 * @return int media_id of an image row with no file behind it
	 */
	private function haveMedia(AcceptanceTester $I)
	{
		return $I->haveMediaItem(array(
			'media_name'    => self::MEDIA_NAME.'.png',
			'media_caption' => self::MEDIA_NAME,
			'media_url'     => '{e_MEDIA_IMAGE}mmgate/'.self::MEDIA_NAME.'.png',
		));
	}

	/**
	 * Confirm the delete of one row of the list $route renders, with the token of the page at $tokenRoute.
	 *
	 * @param string $route
	 * @param int $id
	 * @param string $tokenRoute
	 * @return void
	 */
	private function postDelete(AcceptanceTester $I, $route, $id, $tokenRoute)
	{
		$token = $I->grabFreshAdminToken($tokenRoute);

		$I->sendPostRequest($route, array(
			'etrigger_delete'         => array($id => $id),
			'etrigger_delete_confirm' => 'Confirm Delete',
			'e-token'                 => $token,
		));
	}
}
