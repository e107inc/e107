<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The custom fields form puts a group's fields on the form and hides their tab through the services it is handed, not the site's shared ones.
 */
class CustomFieldsFormTest extends \Test\Unit
{
	protected function _before()
	{
		require_once(e_HANDLER.'admin_ui.php');
		require_once(__DIR__.'/fixtures/CustomFieldsFormProbeFixture.php');
	}

	public function testAGroupsFieldsGoOnTheTabOfTheCustomFieldsTheFormIsHanded()
	{
		$fields = new e_customfields();
		$fields->setTab('probe', 'Probe');
		$form = new CustomFieldsFormProbeFixture($fields, new CustomFieldsFormStylesStub());

		$form->show(array('price' => array('title' => 'Price', 'type' => 'text', 'writeParms' => '', 'help' => '')));

		self::assertSame('probe', $form->getFieldAttr('probe_fields__price', 'tab'));
		self::assertArrayHasKey('probe', $form->getTabs());
	}

	public function testAGroupWithoutFieldsHidesTheTabThroughTheStylesTheFormIsHanded()
	{
		$styles = new CustomFieldsFormStylesStub();
		$form = new CustomFieldsFormProbeFixture(new e_customfields(), $styles);

		$form->show(null);

		self::assertSame(array('.nav-tabs li a[href="#additional"] { display: none; }'), $styles->rules);
	}
}
