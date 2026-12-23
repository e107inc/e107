<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A DB Table Field reads neither the core preferences nor a column holding a credential, and reads any other table as before.
 */
class e107_user_extendedDbFieldTest extends \Test\Unit
{
	const FAILED = "<span class='label label-danger'>Failed to load (misconfigured. See debug for more info.)</span>";

	const PROBE = 'dbfield_probe';

	/** @var e107_user_extended */
	private $ue;

	protected function _before()
	{
		$this->ue = e107::getUserExt();
	}

	protected function _after()
	{
		$id = e107::getDb()->createQueryBuilder()
			->select('user_extended_struct_id')->from('user_extended_struct')
			->where('user_extended_struct_name', self::PROBE)
			->fetchOne();

		if ($id)
		{
			$this->ue->user_extended_remove($id, self::PROBE);
		}

		$this->ue->init();
		$this->forgetStructure();
	}

	public function testAFieldOverMembersNamesListsThem()
	{
		$html = $this->ue->renderElement($this->struct('user,user_id,user_name'), '');

		$this->assertStringContainsString("<option value='1'", $html);
	}

	/**
	 * @dataProvider credentialFields
	 * @param string $values
	 */
	public function testAFieldOverACredentialListsNothing($values)
	{
		$this->assertSame(self::FAILED, $this->ue->renderElement($this->struct($values), ''));
	}

	/**
	 * @return array[]
	 */
	public function credentialFields()
	{
		return array(
			'password'              => array('user,user_id,user_password'),
			'password in capitals'  => array('user,user_id,USER_PASSWORD'),
			'password as id'        => array('user,user_password,user_name'),
			'password as sort'      => array('user,user_id,user_name,user_password'),
			'session'               => array('user,user_id,user_sess'),
			'address'               => array('user,user_id,user_email'),
			'login name'            => array('user,user_id,user_loginname'),
			'account settings'      => array('user,user_id,user_prefs'),
			'preferences'           => array('core,e107_name,e107_value'),
			'page password'         => array('page,page_id,page_password'),
			'password reset codes'  => array('tmp,tmp_time,tmp_info'),
			'reset codes, capitals' => array('TMP,tmp_time,tmp_info'),
			'failed logins'         => array('generic,gen_id,gen_chardata'),
			'who is online'         => array('online,online_timestamp,online_location'),
			'admin log'             => array('admin_log,dblog_id,dblog_remarks'),
		);
	}

	public function testAStoredValueOverAPasswordShowsNothing()
	{
		$this->ue->user_extended_add(self::PROBE, 'Probe', EUF_DB_FIELD, '', 'user,user_id,user_password', '', 0, e_UC_MEMBER, e_UC_MEMBER, e_UC_MEMBER);
		$this->ue->init();

		$this->assertNull($this->ue->renderValue('1', 'user_'.self::PROBE));
	}

	public function testTheUserModelGivesTheTextOfAStoredValue()
	{
		$this->assertSame(e107::getSystemUser(1, false)->getName(), $this->modelValue('user,user_id,user_name,user_name'));
	}

	public function testTheUserModelGivesNothingFromAPassword()
	{
		$this->assertNull($this->modelValue('user,user_id,user_password,user_name'));
	}

	/**
	 * @param string $values
	 * @return mixed what the user model gives for member 1, whose stored value is 1
	 */
	private function modelValue($values)
	{
		$db = e107::getDb();
		$column = 'user_'.self::PROBE;

		$this->ue->user_extended_add(self::PROBE, 'Probe', EUF_DB_FIELD, '', $values, '', 0, e_UC_MEMBER, e_UC_MEMBER, e_UC_MEMBER);
		$this->ue->init();
		$db->execute("INSERT INTO `#user_extended` (user_extended_id, ".$column.") VALUES (1, '1') ON DUPLICATE KEY UPDATE ".$column." = '1'");
		$this->forgetStructure();

		return e107::getSystemUser(1, false)->getSystem(self::PROBE, null, true, false);
	}

	private function forgetStructure()
	{
		e107::getCache()->clear_sys('nomd5_user_extended_struct', false);
		e107::setRegistry('core/e107/singleton/e_user_extended_structure_tree', null);
		e107::setRegistry('core/e107/user/1', null);
	}

	/**
	 * @param string $values
	 * @return array
	 */
	private function struct($values)
	{
		return array(
			'user_extended_struct_name'     => self::PROBE,
			'user_extended_struct_type'     => EUF_DB_FIELD,
			'user_extended_struct_values'   => $values,
			'user_extended_struct_parms'    => '',
			'user_extended_struct_default'  => '',
			'user_extended_struct_required' => 0,
		);
	}
}
