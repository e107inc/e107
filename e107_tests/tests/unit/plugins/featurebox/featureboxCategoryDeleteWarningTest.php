<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * @group plugins
 *
 * The warning the feature box admin gives when asked to delete a category its items still use.
 */
class featureboxCategoryDeleteWarningTest extends \Test\Unit
{
	use \Test\ScriptClassPages;
	use \Test\HtmlAttributes;

	const POSTED = '<b title="x onmouseover=featureboxCategoryDeleteWarningTest() y">Probe</b>';

	const TEMPLATE = 'featureboxCategoryDeleteWarningTest';

	protected function _after()
	{
		e107::getDb()->createQueryBuilder()->delete('featurebox')->where('fb_template', self::TEMPLATE)->execute();
		e107::getDb()->createQueryBuilder()->delete('featurebox_category')->where('fb_category_template', self::TEMPLATE)->execute();
	}

	public function testTheWarningPrintsTheTitleAsItsAuthorWroteIt()
	{
		$warning = $this->warningFor(e107::getParser()->toDBWithoutScript(self::POSTED));

		self::assertSame(array(), $this->handlerAttributes($warning), $warning);
		self::assertSame(array('x onmouseover=featureboxCategoryDeleteWarningTest() y'), $this->attributesOf($warning, '//strong/b/@title'), $warning);
	}

	public function testTheWarningPrintsAPlainTitleAsBefore()
	{
		self::assertSame("Can't delete <strong>Still in use</strong> - category is in use!", $this->warningFor('Still in use'));
	}

	public function testTheWarningPrintsAShortcodeInATitleAsTyped()
	{
		self::assertSame("Can't delete <strong>{SITENAME} title</strong> - category is in use!", $this->warningFor('{SITENAME} title'));
	}

	public function testTheWarningPrintsALanguageTermsNameAsTyped()
	{
		self::assertSame("Can't delete <strong>LAN_SEARCH</strong> - category is in use!", $this->warningFor('LAN_SEARCH'));
	}

	/**
	 * @param string $title the category title as stored
	 * @return string the warning the delete gave
	 */
	private function warningFor($title)
	{
		$id = (int) e107::getDb()->createQueryBuilder()->insert('featurebox_category')->insertGetId(array(
			'fb_category_title'    => $title,
			'fb_category_icon'     => '',
			'fb_category_template' => self::TEMPLATE,
			'fb_category_random'   => 0,
			'fb_category_class'    => e_UC_PUBLIC,
			'fb_category_limit'    => 0,
			'fb_category_parms'    => '',
		));

		e107::getDb()->createQueryBuilder()->insert('featurebox')->values(array(
			'fb_title'    => self::TEMPLATE,
			'fb_text'     => 'Text',
			'fb_template' => self::TEMPLATE,
			'fb_imageurl' => '',
			'fb_image'    => '',
			'fb_category' => $id,
		))->execute();

		$page = $this->openAsScriptClass(e_UC_NOBODY, 'e107_plugins/featurebox/admin_config.php', 'mode=category&action=list',
			array('etrigger_delete' => array($id => 'Delete')));

		self::assertSame(1, preg_match("#Can't delete <strong>.*?</strong> - category is in use!#s", $page, $warning), "no warning was given:\n".$page);

		return $warning[0];
	}
}
