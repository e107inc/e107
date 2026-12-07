<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * An admin list's filter and batch menus by member list each member by their display name.
 */
class adminUiUserFilterTest extends \Codeception\Test\Unit
{
	use \Test\MemberRows;

	/** @var string scratch table, without its prefix */
	private $table = 'admin_user_filter';

	protected function _after()
	{
		e107::getDb()->gen('DROP TEMPORARY TABLE IF EXISTS `'.MPREFIX.$this->table.'`');
		$this->dropMemberRows();
	}

	public function testTheFilterByMemberListsAMemberNamedAfterAConstantByTheirName()
	{
		$id = $this->haveMemberNamed('e_ROOT', 'e107tests_filter_constant');
		e107::getDb()->gen('CREATE TEMPORARY TABLE `'.MPREFIX.$this->table.'` (filter_author int unsigned NOT NULL)');
		e107::getDb()->gen('INSERT INTO `'.MPREFIX.$this->table.'` (filter_author) VALUES ('.$id.')');

		require_once(e_HANDLER.'admin_ui.php');
		require_once(__DIR__.'/fixtures/AdminUiBatchProbeFixture.php');

		$ui = new AdminUiBatchProbeFixture();
		$ui->setRequest(new e_admin_request('mode=main&action=list'));
		$ui->setProbeFields(array(
			'filter_author' => array('title' => 'Author', 'type' => 'user', 'data' => 'int', 'filter' => true, 'batch' => true,
				'field' => 'filter_author', 'table' => $this->table),
		));
		$form = new e_admin_form_ui($ui);

		self::assertStringContainsString("<option value='filter_author__".$id."'>e_ROOT</option>", $form->renderBatchFilter('filter'));
		self::assertStringContainsString("<option value='filter_author__".$id."'>e_ROOT</option>", $form->renderBatchFilter('batch'));
	}
}
