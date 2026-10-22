<?php

/** A members-only gallery category's images, against the first gallery's page. */
class GalleryCategoryVisibilityCest
{
	/** The first gallery, which every visitor may open. */
	const FIRST_GALLERY = '/e107_plugins/gallery/gallery.php?cat=gallery_image';

	/** The name the gallery gives its second category. */
	const MEMBERS_CATEGORY = 'gallery_image_2';

	/** Carried by the members' image's name and caption, so either rendering of it shows. */
	const MEMBERS_IMAGE = 'gallerycatvis';

	public function aGuestDoesNotSeeAMembersGalleryThroughTheFirstGallery(AcceptanceTester $I)
	{
		$I->wantTo('Keep a members-only gallery\'s images off the first gallery\'s page for a guest');

		$this->haveMembersGallery($I);

		$I->amOnPage(self::FIRST_GALLERY);

		$I->seeInSource('butterfly.jpg');
		$I->dontSeeInSource(self::MEMBERS_IMAGE);
	}

	public function aMemberStillSeesTheMembersGallery(AcceptanceTester $I)
	{
		$I->wantTo('Show a members-only gallery\'s images to a member');

		$this->haveMembersGallery($I);
		$I->haveMember('gallerycatvis_member', 'gallerycatvis_member');
		$I->loginAsMember('gallerycatvis_member', 'gallerycatvis_member');

		$I->amOnPage('/e107_plugins/gallery/gallery.php?cat='.self::MEMBERS_CATEGORY);

		$I->seeInSource(self::MEMBERS_IMAGE);
	}

	/**
	 * A second gallery category visible to members only, holding one image with the user class an upload gives it.
	 *
	 * @return void
	 */
	private function haveMembersGallery(AcceptanceTester $I)
	{
		$I->havePluginInstalled('gallery');

		$I->haveMediaCategory(array(
			'media_cat_owner'    => 'gallery',
			'media_cat_category' => self::MEMBERS_CATEGORY,
			'media_cat_title'    => 'Members gallery',
			'media_cat_sef'      => 'members-gallery',
			'media_cat_class'    => 253,
			'media_cat_order'    => 2,
		));

		$I->haveMediaItem(array(
			'media_name'     => self::MEMBERS_IMAGE.'.png',
			'media_caption'  => self::MEMBERS_IMAGE,
			'media_category' => self::MEMBERS_CATEGORY,
			'media_url'      => '{e_MEDIA_IMAGE}'.self::MEMBERS_IMAGE.'/'.self::MEMBERS_IMAGE.'.png',
		));
	}
}
