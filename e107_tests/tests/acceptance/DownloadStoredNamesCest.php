<?php

/**
 * The download pages print a name an HTML author saved as that HTML, with each attribute value quoted, and a download's author as text.
 */
class DownloadStoredNamesCest
{
	/** @var int */
	private $category;

	/** @var int */
	private $download;

	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('download');

		$this->category = $I->haveInDatabase('e107_download_category', array(
			'download_category_name' => 'Dlq7n category '.$this->stored('b', 'category'), 'download_category_description' => 'fixture',
			'download_category_icon' => '', 'download_category_parent' => 0, 'download_category_class' => 0,
			'download_category_order' => 1, 'download_category_sef' => 'dlq7n-category-'.uniqid(),
		));
		$mirror = $I->haveInDatabase('e107_download_mirror', array(
			'mirror_name' => 'Dlq7n mirror '.$this->stored('s', 'mirror'), 'mirror_url' => '/e107_images/button.png?dlq7n',
			'mirror_image' => '', 'mirror_location' => 'Dlq7n location '.$this->stored('u', 'location'), 'mirror_description' => '',
			'mirror_count' => 0,
		));
		$this->download = $I->haveInDatabase('e107_download', array(
			'download_name' => 'Dlq7n download '.$this->stored('i', 'name'), 'download_url' => '',
			'download_sef' => 'dlq7n-download-'.uniqid(), 'download_author' => 'Dlq7n author '.$this->stored('em', 'author'),
			'download_author_email' => '', 'download_author_website' => '',
			'download_description' => 'fixture', 'download_keywords' => '', 'download_filesize' => 12,
			'download_requested' => 0, 'download_category' => $this->category, 'download_active' => 1,
			'download_datestamp' => time() - 3600, 'download_thumb' => '', 'download_image' => '',
			'download_comment' => 0, 'download_class' => 0, 'download_mirror' => $mirror.',/e107_images/button.png?dlq7n,0'.chr(1),
			'download_mirror_type' => 1, 'download_visible' => 0,
		));
	}

	public function theViewPageKeepsEachStoredAttributeValueQuoted(AcceptanceTester $I)
	{
		$I->amOnPage('/e107_plugins/download/download.php?action=view&id='.$this->download);

		$I->see('Dlq7n download');
		$I->seeElement('i[title="x autofocus onfocus=dlq7n_name() y"]');
		$I->see('Dlq7n author <em title="x autofocus onfocus=dlq7n_author() y">author</em>');
		$I->dontSeeElement('em[title^="x autofocus"]');
		$I->dontSeeElement('[onfocus^="dlq7n"]');
	}

	public function theListPageKeepsEachStoredAttributeValueQuoted(AcceptanceTester $I)
	{
		$I->amOnPage('/e107_plugins/download/download.php?action=list&id='.$this->category);

		$I->seeElement('i[title="x autofocus onfocus=dlq7n_name() y"]');
		$I->see('Dlq7n author <em title="x autofocus onfocus=dlq7n_author() y">author</em>');
		$I->dontSeeElement('em[title^="x autofocus"]');
		$I->dontSeeElement('[onfocus^="dlq7n"]');
	}

	public function theMirrorPageKeepsEachStoredAttributeValueQuoted(AcceptanceTester $I)
	{
		$I->amOnPage('/e107_plugins/download/download.php?action=mirror&id='.$this->download);

		$I->see('Dlq7n mirror');
		$I->seeElement('s[title="x autofocus onfocus=dlq7n_mirror() y"]');
		$I->seeElement('u[title="x autofocus onfocus=dlq7n_location() y"]');
		$I->dontSeeElement('[onfocus^="dlq7n"]');
	}

	/**
	 * @param string $tag
	 * @param string $field
	 * @return string an element as toDB() stores it for an author who may post HTML
	 */
	private function stored($tag, $field)
	{
		return '<'.$tag.' title=&quot;x autofocus onfocus=dlq7n_'.$field.'() y&quot;>'.$field.'</'.$tag.'>';
	}
}
