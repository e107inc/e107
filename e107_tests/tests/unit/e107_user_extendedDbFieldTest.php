<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A DB Table Field reads no credential and nothing e107 keeps for one person, for administrators or for a user class, and reads any other table as before.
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

	/**
	 * @dataProvider columnsTheUserModelRefuses
	 * @param string $values
	 */
	public function testTheUserModelGivesNothingFromAColumnNoFieldShows($values)
	{
		$this->assertNull($this->modelValue($values));
	}

	/**
	 * @return array[]
	 */
	public function columnsTheUserModelRefuses()
	{
		return array(
			'password'          => array('user,user_id,user_password,user_name'),
			'address'           => array('user,user_id,user_email,user_name'),
			'name with a hash'  => array('#user,user_id,user_email,user_name'),
		);
	}

	/**
	 * @dataProvider columnsNotForEverybody
	 * @param string $values
	 */
	public function testAFieldOverWhatIsNotForEverybodyListsNothing($values)
	{
		$this->assertSame(self::FAILED, $this->ue->renderElement($this->struct($values), ''));
	}

	/**
	 * @return array[]
	 */
	public function columnsNotForEverybody()
	{
		return array(
			'social login'          => array('user,user_id,user_xup'),
			'chat message'          => array('chatbox,cb_id,cb_message'),
			'private message'       => array('private_msg,pm_id,pm_text'),
			'message, no text'      => array('private_msg,pm_id,pm_from'),
			'forum post'            => array('forum_post,post_id,post_entry'),
			'page text'             => array('page,page_id,page_text'),
			'page text as sort'     => array('page,page_id,page_title,page_text'),
			'news body'             => array('news,news_id,news_body'),
			'members answers'       => array('user_extended,user_extended_id,user_hidden_fields'),
			'capitals'              => array('Page,page_id,PAGE_TEXT'),
			'table of a language'   => array('lan_french_page,page_id,page_text'),
			'message in a language' => array('lan_french_private_msg,pm_id,pm_text'),
			'spaces'                => array('page, page_id, page_text'),
		);
	}

	/**
	 * @dataProvider namedColumns
	 * @param string $values
	 * @param bool $everybody whether e107 shows these names to everybody
	 */
	public function testANameOrAnotherTableIsReadAsBefore($values, $everybody)
	{
		$this->assertTrue($this->ue->isReadableDbField($values));
		$this->assertSame($everybody, $this->ue->isReadableDbField($values, true));
	}

	/**
	 * @return array[]
	 */
	public function namedColumns()
	{
		return array(
			'member names'       => array('user,user_id,user_name,user_name', true),
			'news categories'    => array('news_category,category_id,category_name', true),
			'countries'          => array('user_extended_country,country_iso,country_name,country_name', true),
			'categories, French' => array('lan_french_news_category,category_id,category_name', true),
			'real names'         => array('user,user_id,user_login', false),
			'names by real name' => array('user,user_id,user_name,user_login', false),
			'page titles'        => array('page,page_id,page_title', false),
			'forum names'        => array('forum,forum_id,forum_name', false),
			'class names'        => array('userclass_classes,userclass_id,userclass_name', false),
			'another plugin'     => array('fanfiction_authors,uid,penname,penname', false),
		);
	}

	public function testATableAskedAboutBeforeChangesNoLaterAnswer()
	{
		$odd = array('foo(', 'a|b', '.+', 'a/b', '', 'lan_<b>_user', "lan_a\nb_user", 'lan_'.str_repeat('_', 8000).'_user');

		foreach($odd as $table)
		{
			$this->assertFalse($this->ue->isReadableDbField($table.',user_id,user_name'), substr($table, 0, 20));
			$this->assertFalse($this->ue->isReadableDbField($table.',user_id,user_name', true), substr($table, 0, 20));
		}

		foreach(array('msg', 'user_msg', 'SHOP_ORDERS', 'lan_', 'shop_x_session') as $table)
		{
			$this->assertTrue($this->ue->isReadableDbField($table.',a,b,c'), $table);
		}

		$this->assertFalse($this->ue->isReadableDbField('private_msg,pm_id,pm_text'));
		$this->assertFalse($this->ue->isReadableDbField('user,user_id,user_email'));
		$this->assertFalse($this->ue->isReadableDbField('lan_french_private_msg,pm_id,pm_text'));
		$this->assertFalse($this->ue->isReadableDbField('lan_chinese_trad_user,user_id,user_email'));
		$this->assertFalse($this->ue->isReadableDbField('user,e107_user.user_email,user_name'));
		$this->assertTrue($this->ue->isReadableDbField('lan_french_user,user_id,user_name', true));
		$this->assertFalse($this->ue->isReadableDbField('shop_x_user,user_id,user_name', true));
	}

	public function testANameThatCannotBeCheckedShowsNothing()
	{
		$refused = array(
			'user,user_id,user_password',
			'lan_french_private_msg,pm_id,pm_text',
			'lan_'.str_repeat('a_', 24).'private_msg,pm_id,pm_text',
		);
		$readable = array();
		$limit = ini_get('pcre.backtrack_limit');

		for($i = 0; $i <= 100; $i++)
		{
			ini_set('pcre.backtrack_limit', $i);
			$readable = array_merge($readable, array_filter($refused, array($this->ue, 'isReadableDbField')));
		}

		ini_set('pcre.backtrack_limit', $limit);

		$this->assertSame(array(), $readable);
	}

	public function testARequiredFieldThatShowsNothingIsNotAskedFor()
	{
		$required = array('user_extended_struct_required' => 1, 'user_extended_struct_parms' => '^,^^,^');

		$this->assertTrue($this->ue->user_extended_validate_entry('', $required + $this->struct('user,user_id,user_name')));
		$this->assertFalse($this->ue->user_extended_validate_entry('', $required + $this->struct('private_msg,pm_id,pm_text')));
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
