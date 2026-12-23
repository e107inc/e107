<?php
	/**
	 * e107 website system
	 *
	 * Copyright (C) 2008-2019 e107 Inc (e107.org)
	 * Released under the terms and conditions of the
	 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
	 *
	 */


	class e107_user_extendedTest extends \Test\Unit
	{

		private $structTypes;
		private $structLabels;
		private $userValues;
		private $structRequired;
		private $structValues;
		private $structDefault;
		private $structParent;

		/** @var e107_user_extended */
		protected $ue;


		protected function _before()
		{

			try
			{
				$this->ue = e107::getUserExt(); // $this->make('e107_user_extended');
			}
			catch(Exception $e)
			{
				$this->assertTrue(false, "Couldn't load e107_user_extended object");
			}

			$this->structTypes = array(
			'text'          => EUF_TEXT,
			'homepage'      => EUF_TEXT,
			'radio'         => EUF_RADIO,
			'dropdown'      => EUF_DROPDOWN,
			'dbfield'       => EUF_DB_FIELD,
			'textarea'      => EUF_TEXTAREA,
			'integer'       => EUF_INTEGER,
			'date'          => EUF_DATE,
			'language'      => EUF_LANGUAGE,
			'list'          => EUF_PREDEFINED,
			'checkbox'	    => EUF_CHECKBOX,
			'predefined'    => EUF_PREFIELD, //  Used in plugin installation routine.
			'addon'         => EUF_ADDON,
			'country'       => EUF_COUNTRY,
			'richtextarea' 	=> EUF_RICHTEXTAREA,
			);

			$this->structLabels = array (
			  'text'         => 'Text',
			  'homepage'     => 'UE_LAN_HOMEPAGE', // test constant use as well.
			  'radio'        => 'Radio',
			  'dropdown'     => 'Dropdown',
			  'dbfield'      => 'Dbfield',
			  'textarea'     => 'Textarea',
			  'integer'      => 'Integer',
			  'date'         => 'Date',
			  'language'     => 'Language',
			  'list'         => 'List',
			  'checkbox'     => 'Checkbox',
			  'predefined'   => 'Predefined',
			  'country'      => 'Country',
			  'richtextarea' => 'Richtextarea',
			  'addon'        => 'Addon'
			);

			$this->structValues = array(
				'dropdown'  => 'drop1,drop2,drop3',
				'dbfield'  => 'core_media_cat,media_cat_id,media_cat_title,media_cat_order',
				'list'      => 'timezones',
				'radio'     => 'M => UE_LAN_MALE,F => UE_LAN_FEMALE',
				'checkbox'  => 'check1,check2,check3',
				'addon'     => e107::serialize(
								array('type'=> 'number', 'data' => 'int',  'title' => $this->structLabels['addon']),
								'json')

			);

			$this->structDefault = array(
				'dropdown'  => 'drop2',
				'dbfield'  => '3',
			//	'list'      => 'timezones',
				'radio'     => 'F',
				'checkbox'  => 'check2'

			);

			$this->structParent = array(
				'list'      => 16,
				'radio'     => 16,
				'textarea'  => 16,
				'country'   => 17,
			);

			$this->structRequired = array(
				 'text'         => 1,
				  'homepage'     => 0, // test constant use as well.
				  'radio'        => 1,
				  'dropdown'     => 1,
				  'dbfield'      => 1,
				  'textarea'     => 0,
				  'integer'      => 1,
				  'date'         => 1,
				  'language'     => 1,
				  'list'         => 1,
				  'checkbox'     => 1,
				  'predefined'   => 1,
				  'country'      => 1,
				  'richtextarea' => 1,
				  'addon'        => 1
			);

			// clear the table.
			$sql = e107::getDb();
			$sql->truncate('user_extended_struct');

			// Add a field of each type.
			foreach($this->structTypes as $k=> $v)
			{
				$value = (isset($this->structValues[$k])) ? $this->structValues[$k] : null;

				$insert = array(
					'name'      => $k,
					'text'      => $this->structLabels[$k],
					'type'      => $v,
					'parms'     => null,
					'values'    => (isset($this->structValues[$k])) ? $this->structValues[$k] : null,
					'default'   => (isset($this->structDefault[$k])) ? $this->structDefault[$k] : null,
					'parent'    => (isset($this->structParent[$k])) ? $this->structParent[$k] : 0,
					'required'    => (isset($this->structRequired[$k])) ? $this->structRequired[$k] : 0,
					'read'         => e_UC_MEMBER,
					'write'        => e_UC_ADMIN,
					'applicable'   => e_UC_MAINADMIN,
				);

				// simulate data from e_user.php 'settings' method.
				if($v === EUF_ADDON)
				{
					$insert['fieldType']    = 'int(2)';
					$insert['parms']    = '_blank'; // plugin dir.
				}

				$this->ue->user_extended_add($insert);
			//	$this->ue->user_extended_add($k, ucfirst($k), $v , null, $value);
			}

			// Insert a User-Extended Category
			$insertCategory = array(
					'name'         => 'mycategory',
					'text'         => 'Category Name',
					'type'         => 0,
					'read'         => e_UC_PUBLIC,
					'write'        => e_UC_ADMIN,
					'applicable'   => e_UC_MEMBER,
					'order'        => 1,
			);

			if($this->ue->user_extended_add($insertCategory) === false)
			{
				trigger_error("failed to create user-extended category");
			}

					// Insert a User-Extended Category
			$insertCategory2 = array(
					'name'         => 'mycategory2 ',
					'text'         => 'Category Name 2',
					'type'         => 0,
					'read'         => e_UC_ADMIN,
					'write'        => e_UC_ADMIN,
					'applicable'   => e_UC_MEMBER,
					'order'        => 2,
			);

			if($this->ue->user_extended_add($insertCategory2) === false)
			{
				trigger_error("failed to create user-extended category");
			}

			// As $_POSTED.
			$this->userValues = array(
				'text'          => 'Some Text',
				'homepage'      => 'https://e107.org',
				'radio'         => 'M',
				'dropdown'      => 'drop3',
				'dbfield'       => '5',
				'textarea'      => 'Text area value',
				'integer'       => 21,
				'date'          => '2001-01-11',
				'language'      => 'English',
				'list'          => 'America/Aruba',
				'checkbox'	    => array ( 0 => 'value2',  1 => 'value3'),
				'predefined'    => 'predefined', //  Used in plugin installation routine.
		//		'addon'         => EUF_ADDON,
				'country'       => 'us',
				'richtextarea' 	=> '<b>Rich text</b>',

			);

			$this->ue->init();

		}

		public function testSetGet()
		{
			// set them all first.
			foreach($this->userValues as $field => $value)
			{
				$this->ue->set(1, $field, $value); // set user extended value for user_id:  1.
			}

			foreach($this->userValues as $field => $value)
			{
				$result = $this->ue->get(1, $field); // retrieve value for $field of user_id: 1.
				$this->assertSame($this->userValues[$field], $result);
			}


		}

		/**
		 * FIXME - has problems with shuffling. 
		 */

		public function testUserExtendedFieldShortcode()
		{
			$sc = e107::getScBatch('usersettings');
			$sc->reset();

			$perms = array(e_UC_PUBLIC, e_UC_MEMBER, e_UC_ADMIN,  e_UC_MAINADMIN);
			$sc->setVars(array('userclass_list' => implode(',',$perms)));

			$result = $sc->sc_userextended_field('radio');
			$this->assertStringContainsString("Radio <span class='required'", $result);


		}


		/**
		 * Test the {USER_EXTENDED} shortcode.
		 */
		public function testUserExtendedShortcode()
		{
		//	$this->fixRegistry('before');

			foreach($this->userValues as $field => $value)
			{
				$this->ue->set(1, $field, $value); // set user extended value for user_id:  1.
			}

			$legacyExpectedValues = array (
			  'text'         => 'Some Text',
			  'homepage'     => 'https://e107.org',
			  'radio'        => 'Male',
			  'dropdown'     => 'drop3',
			  'dbfield'      => 'News',
			  'textarea'     => 'Text area value',
			  'integer'      => '21',
			  'date'         => '2001-01-11',
			  'language'     => 'English',
			  'list'         => 'America/Aruba (-04:00)',
			  'checkbox'     => 'value2, value3',
			  'predefined'   => 'predefined',
			  'country'      => 'United States',
			  'richtextarea' => '<b>Rich text</b>',

			);

			$tp = e107::getParser();

			foreach($this->userValues as $field => $value)
			{
				$parm = $field.'.value.1';
				$result = $tp->parseTemplate('{USER_EXTENDED='.$parm.'}', true);  // retrieve value for $field of user_id: 1.
				$this->assertEquals($legacyExpectedValues[$field], $result);
			}


			foreach($this->userValues as $field => $value)
			{
				$parm = $field.'.text.1';
				$result = $tp->parseTemplate('{USER_EXTENDED='.$parm.'}', true);  // retrieve value for $field of user_id: 1.
				$expected = defset($this->structLabels[$field],$this->structLabels[$field]);
				$this->assertEquals($expected, $result);
			}


			$legacyExpectedLabelValues = array (
				  'text'         => 'Text: Some Text',
				  'homepage'     => 'Homepage: https://e107.org',
				  'radio'        => 'Radio: Male',
				  'dropdown'     => 'Dropdown: drop3',
				  'dbfield'      => 'Dbfield: News',
				  'textarea'     => 'Textarea: Text area value',
				  'integer'      => 'Integer: 21',
				  'date'         => 'Date: 2001-01-11',
				  'language'     => 'Language: English',
				  'list'         => 'List: America/Aruba (-04:00)',
				  'checkbox'     => 'Checkbox: value2, value3',
				  'predefined'   => 'Predefined: predefined',
				  'country'      => 'Country: United States',
				  'richtextarea' => 'Richtextarea: <b>Rich text</b>',
			);

			foreach($this->userValues as $field => $value)
			{
				$parm = $field.'.text_value.1';
				$result = $tp->parseTemplate('{USER_EXTENDED='.$parm.'}', true);  // retrieve value for $field of user_id: 1.
				$this->assertEquals($legacyExpectedLabelValues[$field], $result);

			}

			$legacyExpectedIcons = array (
			  'text'         => '',
			  'homepage'     => 'e107_images/user_icons/user_homepage.png\' style=\'width:16px; height:16px\' alt=\'\' />',
			  'radio'        => '',
			  'dropdown'     => '',
			  'dbfield'      => '',
			  'textarea'     => '',
			  'integer'      => '',
			  'date'         => '',
			  'language'     => '',
			  'list'         => '',
			  'checkbox'     => '',
			  'predefined'   => '',
			  'country'      => '',
			  'richtextarea' => '',

			);

			foreach($this->userValues as $field => $value)
			{
				if(!isset($legacyExpectedIcons[$field]))
				{
					continue;
				}

				$parm = $field.'.icon.1';
				$result = (string) $tp->parseTemplate('{USER_EXTENDED='.$parm.'}', true);  // retrieve value for $field of user_id: 1.

				if(empty($result) && empty($legacyExpectedIcons[$field]))
				{
					continue;
				}

				$this->assertStringContainsString($legacyExpectedIcons[$field], $result);
			}

		//	$this->fixRegistry('after');
		}


		public function testUserExtendedAllShortcode()
		{
			e107::getUserExt()->init();

			/** @var usersettings_shortcodes $sc */
			$sc = e107::getScBatch('usersettings');
			$sc->wrapper('not-a-real-wrapper');
			$sc->reset();

			$sc->setVars(array('userclass_list' => '253,251,0,254,250', 'user_hidden_fields' => ''));

			$result = e107::getParser()->parseTemplate('{USEREXTENDED_ALL}', false, $sc);

			$this->assertStringContainsString('<h3>Category Name</h3>',$result);
			$this->assertStringContainsString('<h3>Category Name 2</h3>',$result);
			$this->assertStringContainsString('<h3>Miscellaneous</h3>', $result);

		}

		/**
		 * Both categories the fixture creates are writable by admins only, and
		 * loadUECatData() falls back to USERCLASS_LIST when the batch carries no
		 * userclass_list of its own. The batch is a singleton, so this asked for
		 * whatever classes the last test to call setVars() happened to leave
		 * behind, and counted one category rather than three whenever that was
		 * nobody.
		 */
		public function testloadUECatData()
		{
			/** @var usersettings_shortcodes $sc */
			$sc = e107::getScBatch('usersettings');

			$perms = array(e_UC_PUBLIC, e_UC_MEMBER, e_UC_ADMIN, e_UC_MAINADMIN);
			$sc->setVars(array('userclass_list' => implode(',', $perms)));

			$data = $sc->loadUECatData('write');
			$this->assertCount(3, $data); // 3 categories including "Misc"

		}


		public function testloadUEFieldData()
		{
			/**
			 * All fields have been created with the following.
			 * 	'read'         => e_UC_MEMBER,
				'write'        => e_UC_ADMIN,
				'applicable'   => e_UC_MAINADMIN,
			 *
			 * 		$this->structParent = array(
				'list'      => 16,
				'radio'     => 16,
				'textarea'  => 16,
				'country'   => 17,
			);
			 */

			$sc = e107::getScBatch('usersettings');

			$perms = array(e_UC_PUBLIC, e_UC_MEMBER, e_UC_ADMIN,  e_UC_MAINADMIN);
			$sc->setVars(array('userclass_list' => implode(',',$perms)));

			// Load Fields from parent =  0
			$data = $sc->loadUEFieldData('write', 0);
			$this->assertArrayHasKey('text', $data);
			$this->assertArrayHasKey('homepage', $data);
			$this->assertArrayNotHasKey('radio', $data);

			// Load Fields from parent = 16
			$data = $sc->loadUEFieldData('write', 16);
			$this->assertArrayHasKey('radio', $data);
			$this->assertArrayHasKey('list', $data);
			$this->assertArrayHasKey('textarea', $data);

			// Load Fields from parent = 17
			$data = $sc->loadUEFieldData('write', 17);
			$this->assertArrayHasKey('country', $data);


			$perms = array(e_UC_GUEST); // ie USERCLASS_LIST
			$sc->setVars(array('userclass_list' => implode(',',$perms)));
			$data = $sc->loadUEFieldData('write', 16);
			$this->assertCount(0, $data);  // should be empty

		}

		public function testSignupExtendedUserFieldsShortcode()
		{
		//	$this->fixRegistry('before');
			return null; // FIXME - inconsistent results.


			e107::getUserExt()->init();
			$sc = e107::getScBatch('signup');


			$template = array(
				'extended-category'     => "\n-- {EXTENDED_CAT_TEXT} --\n",
				'extended-user-fields'  => "<label>{EXTENDED_USER_FIELD_TEXT}{EXTENDED_USER_FIELD_REQUIRED}</label>\n" // {EXTENDED_USER_FIELD_EDIT}
			);

			$expected = array(
				"<label>Text<span class='required'><!-- empty --></span></label>",
				"<label>Dropdown<span class='required'><!-- empty --></span></label>",
				"<label>Dbfield<span class='required'><!-- empty --></span></label>",
				"<label>Integer<span class='required'><!-- empty --></span></label>",
				"<label>Date<span class='required'><!-- empty --></span></label>",
				"<label>Language<span class='required'><!-- empty --></span></label>",
				"<label>Checkbox<span class='required'><!-- empty --></span></label>",
				"<label>Predefined<span class='required'><!-- empty --></span></label>",
				"<label>Addon<span class='required'><!-- empty --></span></label>",
				"<label>Richtextarea<span class='required'><!-- empty --></span></label>",
				"-- Category Name --",
				"<label>Radio<span class='required'><!-- empty --></span></label>",
				"<label>List<span class='required'><!-- empty --></span></label>",
				"-- Category Name 2 --",
				"<label>Country<span class='required'><!-- empty --></span></label>"
			);

			$sc->template = $template;

			$this->assertNotEmpty($sc->template);

			$result = e107::getParser()->parseTemplate('{SIGNUP_EXTENDED_USER_FIELDS}', false, $sc);
			foreach($expected as $exp)
			{
				$this->assertStringContainsString($exp, $result);
			}


			foreach($this->structRequired as $field=>$v)
			{
				if($v === 0)
				{
					$this->assertStringNotContainsString($this->structLabels[$field], $result);
				}

			}

		//	$this->fixRegistry('after');

		}

		private function fixRegistry($mode)
		{
			return null;
			$regID = 'core/e107/singleton/e107_user_extended';

			static $originalRegistry;

			if($mode == 'before')
			{
				$originalRegistry = e107::getRegistry($regID);
				e107::setRegistry($regID, $this->ue);
			}

			if($mode === 'after')
			{
				e107::setRegistry($regID, $originalRegistry);
			}


		}

		public function testGetStructure()
		{
		//	e107::setRegistry('core/userextended/structure'); // clear the registry.

			$result = $this->ue->getStructure();

			foreach($this->structTypes as $k=> $v)
			{
				$key = 'user_'.$k;
				$this->assertArrayHasKey($key,$result);
				$this->assertEquals($k, $result[$key]['user_extended_struct_name']);

			}

		}
		public function testGetFieldType()
		{

			foreach($this->structTypes as $field=>$type)
			{
				$fieldname = 'user_'.$field;
				$result = $this->ue->getFieldType($fieldname);
				$this->assertEquals($type, $result);
			}


		}

		public function testGetFieldValues()
		{
			foreach($this->structValues as $key=>$value)
			{
				$result = $this->ue->getFieldValues('user_'.$key);
				$this->assertEquals($value, $result);
			}

		}

		public function testGetFieldLabel()
		{
			foreach($this->structLabels as $field => $label)
			{
				$result = $this->ue->getFieldLabel('user_'.$field);
				$this->assertSame(defset($label, $label), $result);
			}
		}

		function testGetFieldAttibute()
		{
			foreach($this->structValues as $field=>$val)
			{
				$result = $this->ue->getFieldAttribute('user_'.$field,'values');
				$this->assertSame($val, $result);
			}

		}

		public function testHasPermission()
		{

			/**
			 * All fields have been createad with the following.
			 * 	'read'         => e_UC_MEMBER,
				'write'        => e_UC_ADMIN,
				'applicable'   => e_UC_MAINADMIN,
			 */

			$ret = [];
			foreach($this->structTypes as $field => $name)
			{
				$fid = 'user_'.$field;

				// test public access against read =  member.
				$result = $this->ue->hasPermission($fid,'read', e_UC_PUBLIC);
				$this->assertFalse($result);

				// test member against write = admin.
				$result = $this->ue->hasPermission($fid,'write', e_UC_MEMBER);
				$this->assertFalse($result);

				// test member against write = admin.
				$result = $this->ue->hasPermission($fid,'applicable', e_UC_ADMIN);
				$this->assertFalse($result);

				// test member against write = admin.
				$result = $this->ue->hasPermission($fid,'applicable', e_UC_MAINADMIN);
				$this->assertTrue($result);

			}


		}

		public function testGetFieldTypes()
		{
			$result = $this->ue->getFieldTypes();

			$expected = array (
			  1 => 'Text Box',
			  2 => 'Radio Buttons',
			  3 => 'Drop-Down Menu',
			  4 => 'DB Table Field',
			  5 => 'Textarea',
			  14 => 'Rich Textarea (WYSIWYG)',
			  6 => 'Integer',
			  7 => 'Date',
			  8 => 'Language',
			  9 => 'Predefined list',
			  10 => 'Checkboxes',
			  13 => 'Country',
			);


			$this->assertEquals($expected,$result);

		}

		public function testSanitizeAll()
		{
			$posted = array(
			'user_text'          => "Some text",
			'user_radio'         => "1",
			'user_dropdown'      => "drop-value-1",
			'user_dbfield'      => "extra",
			'user_textarea'      => "Some text",
			'user_integer'       => "3",
			'user_date'          => "2000-01-03",
			'user_language'      => "English",
			'user_list'          => "list-item",
			'user_checkbox'	    => "1",
			'user_predefined'    => "pre-value", //  Used in plugin installation routine.
			'user_addon'         => "pre-value",
			'user_country'       => "USA",
			'user_richtextarea' 	=> "[html]<p>Some text</p>[/html]",


			);

			$expected = array(
			  'user_text' => 'Some text',
			  'user_radio' => '1',
			  'user_dropdown' => 'drop-value-1',
			  'user_dbfield' => 'extra',
			  'user_textarea' => 'Some text',
			  'user_integer' => 3,
			  'user_date' => '2000-01-03',
			  'user_language' => 'English',
			  'user_list' => 'list-item',
			  'user_checkbox' => '1',
			  'user_predefined'   => 'pre-value',
			  'user_addon' => 'pre-value',
			  'user_country' => 'USA',
			  'user_richtextarea' => "[html]<p>Some text</p>[/html]",
			);


			$result = $this->ue->sanitizeAll($posted);

			$this->assertEquals($expected, $result);

		}

		public function testGetCategoryAttribute()
		{
			$result = $this->ue->getCategoryAttribute('mycategory', 'read');
			$this->assertSame(e_UC_PUBLIC, $result);

			$result = $this->ue->getCategoryAttribute('mycategory', 'write');
			$this->assertSame(e_UC_ADMIN, $result);

			$result = $this->ue->getCategoryAttribute('user_text', 'read');
			$this->assertSame(false, $result);

			$result = $this->ue->getCategoryAttribute('not-a-category', 'read');
			$this->assertSame(false, $result);

		}

		public function testGetCategories()
		{
			$expected = array (
			  0 =>
			  array (
			 //   'user_extended_struct_id' => '16',
			    'user_extended_struct_name' => 'mycategory',
			    'user_extended_struct_text' => 'Category Name',
			    'user_extended_struct_type' => '0',
			    'user_extended_struct_parms' => '',
			    'user_extended_struct_values' => '',
			    'user_extended_struct_default' => '',
			    'user_extended_struct_read' => '0',
			    'user_extended_struct_write' => '254',
			    'user_extended_struct_required' => '0',
			    'user_extended_struct_signup' => '0',
			    'user_extended_struct_applicable' => '253',
			    'user_extended_struct_order' => '1',
			    'user_extended_struct_parent' => '0',
			  ),
			  1 =>
			  array (
			//    'user_extended_struct_id' => '17',
			    'user_extended_struct_name' => 'mycategory2',
			    'user_extended_struct_text' => 'Category Name 2',
			    'user_extended_struct_type' => '0',
			    'user_extended_struct_parms' => '',
			    'user_extended_struct_values' => '',
			    'user_extended_struct_default' => '',
			    'user_extended_struct_read' => '254',
			    'user_extended_struct_write' => '254',
			    'user_extended_struct_required' => '0',
			    'user_extended_struct_signup' => '0',
			    'user_extended_struct_applicable' => '253',
			    'user_extended_struct_order' => '2',
			    'user_extended_struct_parent' => '0',
			  ),
			);


			$result = $this->ue->getCategories(false);

			$this->assertNotEmpty($result);

			$id = 0;
			foreach($result as $row)
			{
				unset($row['user_extended_struct_id']);
				$this->assertSame($expected[$id], $row);
				$id++;
			}

		}


		public function testRenderValue()
		{
			$expectedRenderedValues = array (
			  'text'         => 'Some Text',
			  'homepage'     => 'https://e107.org',
			  'radio'        => 'Male',
			  'dropdown'     => 'drop3',
			  'dbfield'      => 'News',
			  'textarea'     => 'Text area value',
			  'integer'      => '21',
			  'date'         => '2001-01-11',
			  'language'     => 'English',
			  'list'         => 'America/Aruba (-04:00)',
			  'checkbox'     => 'value2, value3',
			  'predefined'   => 'predefined',
			  'country'      => 'United States',
			  'richtextarea' => '<b>Rich text</b>',
			);

			foreach($this->userValues as $field => $v)
			{
				$name  = 'user_'.$field;
				$result = $this->ue->renderValue($v, $name);
				$this->assertEquals($expectedRenderedValues[$field], $result);
			}


		}

		/**
		 * A radio field's choices are stored converted, and a choice's label is printed as it was stored, so markup typed into one is text.
		 */
		public function testARadioChoiceLabelIsPrintedAsStored()
		{
			$struct = $this->haveRadioChoices('a =&gt; &lt;b&gt;Alpha&lt;/b&gt;,b|B &amp; Co');
			$form = $this->ue->renderElement($struct, 'a');

			$this->assertStringNotContainsString('<b>', $form);
			$this->assertStringContainsString('&lt;b&gt;Alpha&lt;/b&gt;', $form);
			$this->assertStringContainsString('B &amp; Co', $form);
			$this->assertSame('&lt;b&gt;Alpha&lt;/b&gt;', $this->ue->renderValue('a', 'user_radio'));
			$this->assertSame('B &amp; Co', $this->ue->renderValue('b', 'user_radio'));
		}

		public function testARadioAnswerFindsItsChoiceHoweverItIsStored()
		{
			$this->haveRadioChoices('Paris[E_COMMA] France,Tea &amp; milk,Bed &amp; &quot;breakfast&quot;');

			$this->assertSame('Paris, France', $this->ue->renderValue('Paris, France', 'user_radio'));
			$this->assertSame('Tea &amp; milk', $this->ue->renderValue('Tea &amp; milk', 'user_radio'));
			$this->assertSame('Tea &amp; milk', $this->ue->renderValue('Tea & milk', 'user_radio'));
			$this->assertSame('Bed &amp; &quot;breakfast&quot;', $this->ue->renderValue('Bed &amp; &quot;breakfast&quot;', 'user_radio'));
			$this->assertNull($this->ue->renderValue('Tea', 'user_radio'));
		}

		public function testAPluginsFieldShowsTheAnswerItIsGivenToShow()
		{
			$struct = $this->haveFieldValues('addon', "array('type' => 'date', 'readonly' => 1)");

			$this->assertStringStartsWith('Tea &amp; milk<input', $this->ue->renderElement($struct, 'Tea &amp;amp; milk', array('shown' => 'Tea &amp; milk')));
			$this->assertStringStartsWith('Tea &amp; milk<input', $this->ue->renderElement($struct, 'Tea &amp; milk'));
		}

		public function testAnAnswerPrintedAsHtmlTakesModifiers()
		{
			$this->assertSame('Tea<br />milk', $this->ue->renderValueAsHtml("Tea\nmilk", 'user_textarea'));
			$this->assertSame("Tea\nmilk", $this->ue->renderValueAsHtml("Tea\nmilk", 'user_textarea', 'nobreak,retain_nl'));
		}

		public function testAPluginsDateFieldShowsTheTimeItPosts()
		{
			$struct = $this->haveFieldValues('addon', "array('type' => 'date', 'writeParms' => array('auto' => 1, 'readonly' => 1, 'hidden' => 1))");

			$this->assertSame(1, preg_match('/^(\d{10})<input[^>]* value=\'\1\'/', $this->ue->renderElement($struct, '2026-12-23')));
		}

		public function testAReadOnlyPictureLinksToAnAddressOnly()
		{
			$struct = $this->haveFieldValues('addon', "array('type' => 'image', 'readonly' => 1)");

			$this->assertStringContainsString("href='/tea.png'", $this->ue->renderElement($struct, '/tea.png'));
			$this->assertStringContainsString("href=''", $this->ue->renderElement($struct, 'javascript:go(3)'));

			$struct = $this->haveFieldValues('addon', "array('type' => 'image', 'readonly' => 1, 'writeParms' => array('thumb' => 1))");

			$this->assertStringContainsString("href='/tea.png'", $this->ue->renderElement($struct, '/tea.png'));
			$this->assertStringContainsString("href=''", $this->ue->renderElement($struct, 'javascript:go(3)'));
		}

		public function testARadioChoiceValueStaysInItsAttributeUnderAFormSnippet()
		{
			$struct = $this->haveRadioChoices('x&#039; autofocus onfocus=&#039;alert(1)|Pick');

			$frm = e107::getForm();
			$snippets = $frm->_snippets;
			$frm->_snippets = true;
			e107::setRegistry('core/form/snippet/radio', "<label class='{class}'><input type='radio' {attributes} /> {label}</label>");

			try
			{
				$form = $this->ue->renderElement($struct, '');
			}
			finally
			{
				$frm->_snippets = $snippets;
				e107::setRegistry('core/form/snippet/radio', null);
			}

			$doc = new DOMDocument();
			$doc->loadHTML('<html><body>'.$form.'</body></html>');
			$input = $doc->getElementsByTagName('input')->item(0);

			$this->assertNotNull($input, $form);
			$this->assertFalse($input->hasAttribute('onfocus'), $form);
			$this->assertSame(html_entity_decode('x&#039; autofocus onfocus=&#039;alert(1)', ENT_QUOTES), $input->getAttribute('value'));
		}

		/** Store these choices, as the field definition holds them, on the radio field and return its definition row. */
		private function haveRadioChoices($values)
		{
			return $this->haveFieldValues('radio', $values);
		}

		/** Store these values, as the field definition holds them, on the field and return its definition row. */
		private function haveFieldValues($name, $values)
		{
			$sql = e107::getDb();
			$sql->createQueryBuilder()->update('user_extended_struct')
				->set('user_extended_struct_values', $values)->where('user_extended_struct_name', $name)->execute();
			$this->ue->init();

			return $sql->createQueryBuilder()->select('*')->from('user_extended_struct')->where('user_extended_struct_name', $name)->fetchRow();
		}

		/** Fields of every type whose stored text is printed, and one of a type nobody defined. */
		public function fieldsPrintingText()
		{
			$ret = array();

			foreach(array('user_text', 'user_textarea', 'user_dropdown', 'user_language', 'user_date', 'user_predefined', 'user_addon', 99) as $field)
			{
				$ret['type of '.$field] = array($field);
			}

			return $ret;
		}

		/**
		 * @dataProvider fieldsPrintingText
		 * @param string|int $field
		 */
		public function testRenderValueTakesScriptOutOfAStoredValue($field)
		{
			$html = $this->ue->renderValue('<b>Bold</b><img src="x.png" onerror="alert(1)">', $field);

			$this->assertStringContainsString('<b>Bold</b>', $html);
			$this->assertStringNotContainsString('onerror', $html);
			$this->assertSame('Tom &amp; Jerry &lt;3', $this->ue->renderValue('Tom &amp; Jerry &lt;3', $field));
		}

		/**
		 * Storing turns the quotes of a kept tag into entities, so what was inside one attribute prints as several.
		 *
		 * @dataProvider fieldsPrintingText
		 * @param string|int $field
		 */
		public function testRenderValueTakesScriptOutOfAValueCleanedForStorage($field)
		{
			$html = $this->ue->renderValue('<img src=&quot;x&quot; alt=&quot;a onerror=alert(1) b&quot;>', $field);

			$this->assertStringContainsString('<img', $html);
			$this->assertStringNotContainsString('onerror', $html);
		}

		public function testRenderValueTakesScriptOutOfRichText()
		{
			$html = $this->ue->renderValue('<b>Bold</b><script>alert(1)</script><img src=&quot;x&quot; onerror=&quot;alert(1)&quot;>', 'user_richtextarea');

			$this->assertStringContainsString('<b>Bold</b>', $html);
			$this->assertStringNotContainsString('<script', $html);
			$this->assertStringNotContainsString('onerror', $html);
		}

		public function testRenderValueShowsRichTextAsItWasSaved()
		{
			$tp = e107::getParser();

			foreach(array(
				'<p>Tom &amp; "Jerry", <a href="https://example.com/?a=1&amp;b=2" title="It\'s">here</a> 1 < 2</p>',
				'<ul><li style="color:red">one</li><li><img src="https://example.com/x.png" alt="x"></li></ul><table class="table"><tr><td>é</td></tr></table>',
				"[b]bold[/b]\n[code]<b>x</b>[/code] {SITENAME} \\ \$",
			) as $typed)
			{
				$stored = $tp->toDBWithoutScript($typed);

				$this->assertSame($tp->toHTML($stored, true), $this->ue->renderValue($stored, 'user_richtextarea'));
			}
		}

		/** Links whose title holds quotes, each written another way, before what would be a handler outside the title. */
		public function quotesInsideAnAttribute()
		{
			$ret = array();
			$titles = array(
				'a double quote between single ones' => "'x\"/autofocus/onfocus=void(0)//'",
				'a single quote between double ones' => "\"x'/autofocus/onfocus=void(0)//\"",
				'both kinds'                         => "\"it's &quot;/autofocus/onfocus=void(0)//\"",
				'both kinds, as a number'            => "\"it's &#34;/autofocus/onfocus=void(0)//\"",
				'an encoded entity'                  => "\"it's &amp;quot;/autofocus/onfocus=void(0)//\"",
				'an encoded single quote'            => "'a\"b&amp;#039;/autofocus/onfocus=void(0)//'",
			);

			foreach($titles as $label => $title)
			{
				foreach(array('text', 'textarea', 'dropdown', 'predefined', 'richtextarea') as $field)
				{
					$ret[$label.', '.$field] = array($field, "<a href='/x' title=".$title.">link</a>");
				}
			}

			return $ret;
		}

		/**
		 * The profile shortcode passes the rendered value through toHTML(), which turns entities into quotes.
		 *
		 * @dataProvider quotesInsideAnAttribute
		 * @param string $field
		 * @param string $typed
		 */
		public function testAQuoteInsideAnAttributeStaysThereOnTheProfile($field, $typed)
		{
			foreach(array(e107::getParser()->toDBWithoutScript($typed), $typed) as $stored)
			{
				$html = $this->profileValue($field, $stored);

				$this->assertSame(strpos($html, 'onfocus') !== false, strpos($this->linkTitle($html), 'onfocus') !== false, $html);
			}
		}

		public function testTheProfileShowsOrdinaryMarkupAsItWasSaved()
		{
			$tp = e107::getParser();

			foreach(array(
				'<a href="https://example.com/?a=1&amp;b=2" title="It\'s">here</a>',
				'<p>[b]bold[/b] it\'s "so"</p>',
				'<b>x</b> \\ $5 <code>$a &amp;&amp; {SITENAME}</code>',
			) as $typed)
			{
				$stored = $tp->toDBWithoutScript($typed);

				$this->assertSame($tp->toHTML($stored, true, 'no_make_clickable'), $this->profileValue('text', $stored));
			}
		}

		/** What {USER_EXTENDED} prints for the main administrator's field when it holds $stored. */
		private function profileValue($field, $stored)
		{
			$this->ue->set(1, $field, 'x');
			e107::getDb()->createQueryBuilder()->update('user_extended')->set('user_'.$field, $stored)->where('user_extended_id', 1)->execute();
			e107::setRegistry('core/e107/user/1', null);
			e107::getUser()->load(1, true);

			return e107::getParser()->parseTemplate('{USER_EXTENDED='.$field.'.value.1}', true);
		}

		/** The title of the first link in $html. */
		private function linkTitle($html)
		{
			$doc = new DOMDocument();
			$was = libxml_use_internal_errors(true);
			$doc->loadHTML('<body>'.$html.'</body>');
			libxml_clear_errors();
			libxml_use_internal_errors($was);

			return $doc->getElementsByTagName('a')->item(0)->getAttribute('title');
		}

		public function testRenderValueWarnsNobodyAboutTheScriptItTakesOut()
		{
			$mes = e107::getMessage();
			$mes->reset(false, false, true);

			$this->ue->renderValue('<b>Bold</b><script>alert(1)</script>', 'user_text');
			$warned = $mes->hasMessage(E_MESSAGE_WARNING);
			$mes->reset(false, false, true);

			$this->assertFalse($warned);
		}

		public function testADbTableFieldPrintsWhatItLooksUpWithoutScript()
		{
			$struct = $this->haveFieldValues('dbfield', 'user,user_id,user_signature');
			$was = $this->storeSignature('Tom &amp; <b>Jerry</b></option></select><img src="x.png" onerror="alert(1)">');

			try
			{
				$value = $this->ue->renderValue('1', 'user_dbfield');
				$form = $this->ue->renderElement($struct, '1');
			}
			finally
			{
				$this->storeSignature($was);
			}

			$this->assertStringContainsString('Tom &amp; <b>Jerry</b>', $value);
			$this->assertStringNotContainsString('onerror', $value);
			$this->assertStringContainsString("<option value='1'  selected='selected' >Tom &amp; Jerry</option>", $form);
			$this->assertStringNotContainsString('<img', $form);
		}

		public function testADbTableFieldOffersATextWithALoneAngleBracketWhole()
		{
			$struct = $this->haveFieldValues('dbfield', 'user,user_id,user_signature');
			$was = $this->storeSignature('Size <10 cm');

			try
			{
				$form = $this->ue->renderElement($struct, '');
			}
			finally
			{
				$this->storeSignature($was);
			}

			$this->assertStringContainsString('>Size &lt;10 cm</option>', $form);
		}

		public function testADropDownOffersATextWithATagInCapitalsTheSameWhateverTheLocale()
		{
			$struct = $this->haveFieldValues('dropdown', 'a <I>b</I>');
			e107::getForm();
			$restore = $this->withLocale(LC_CTYPE, self::TURKISH_LOCALE);

			try
			{
				$form = $this->ue->renderElement($struct, '');
			}
			finally
			{
				$restore();
			}

			self::assertStringContainsString('>a b</option>', $form);
		}

		/** Store this signature, as it is, for the main administrator and return the one it replaces. */
		private function storeSignature($signature)
		{
			$was = e107::getDb()->retrieve('user', 'user_signature', 'user_id = 1');
			e107::getDb()->createQueryBuilder()->update('user')->set('user_signature', $signature)->where('user_id', 1)->execute();

			return $was;
		}

		public function testGetFieldNames()
		{
			$expected = array (
			  0 => 'user_text',
			  1 => 'user_homepage',
			  2 => 'user_radio',
			  3 => 'user_dropdown',
			  4 => 'user_dbfield',
			  5 => 'user_textarea',
			  6 => 'user_integer',
			  7 => 'user_date',
			  8 => 'user_language',
			  9 => 'user_list',
			  10 => 'user_checkbox',
			  11 => 'user_predefined',
			  12 => 'user_addon',
			  13 => 'user_country',
			  14 => 'user_richtextarea',
			);

			$result = $this->ue->getFieldNames();

			foreach($expected as $field)
			{
				$this->assertContains($field, $result);
			}

		}
		public function testUser_extended_get_categories()
		{
			$expected = array (
				  'mycategory' =>
				  array (
				    'user_extended_struct_name' => 'mycategory',
				    'user_extended_struct_text' => 'Category Name',
				    'user_extended_struct_type' => '0',
				    'user_extended_struct_parms' => '',
				    'user_extended_struct_values' => '',
				    'user_extended_struct_default' => '',
				    'user_extended_struct_read' => '0',
				    'user_extended_struct_write' => '254',
				    'user_extended_struct_required' => '0',
				    'user_extended_struct_signup' => '0',
				    'user_extended_struct_applicable' => '253',
				    'user_extended_struct_order' => '1',
				    'user_extended_struct_parent' => '0',
				  ),
				  'mycategory2' =>
				  array (
				    'user_extended_struct_name' => 'mycategory2',
				    'user_extended_struct_text' => 'Category Name 2',
				    'user_extended_struct_type' => '0',
				    'user_extended_struct_parms' => '',
				    'user_extended_struct_values' => '',
				    'user_extended_struct_default' => '',
				    'user_extended_struct_read' => '254',
				    'user_extended_struct_write' => '254',
				    'user_extended_struct_required' => '0',
				    'user_extended_struct_signup' => '0',
				    'user_extended_struct_applicable' => '253',
				    'user_extended_struct_order' => '2',
				    'user_extended_struct_parent' => '0',
				  ),
				);

			// Test 1.
			$result = $this->compileCategoryResult($this->ue->user_extended_get_categories());
			$this->assertNotEmpty($result);
			$this->assertEquals($expected, $result);

			// Test 2
			$result = $this->compileCategoryResult($this->ue->user_extended_get_categories(false), false);
			$this->assertNotEmpty($result);
			$this->assertEquals($expected, $result);


		}

		/**
		 * Remove ID since it could change during testing.
		 * @param array $result
		 */
		private function compileCategoryResult($result, $other=true)
		{
			if(empty($result))
			{
				return array();
			}

			$myresult = [];

			if($other === false)
			{
				$result = array($result);
			}

			foreach($result as $row)
			{
				foreach($row as $arr)
				{
					unset($arr['user_extended_struct_id']);
					$id = (string) $arr['user_extended_struct_name'];
					foreach($arr as $field=>$val)
					{
						$myresult[$id][$field] = $val;
					}

				}
			}

			return $myresult;
		}
	// FIXME shuffling may cause the id numbers to change.
		public function testAddFieldTypes()
		{
			$data = array();
			foreach($this->userValues as $k=>$v)
			{
				$data['user_'.$k] = $v;
			}

			$target = array('data'=>$data);
			$this->ue->addFieldTypes($target);

			$this->assertNotEmpty($target['_FIELD_TYPES']);

			$expected =   array (
				'user_text'         => 'todb',
				'user_homepage'     => 'todb',
			    'user_radio'        => 'todb',
			    'user_dropdown'     => 'todb',
			    'user_dbfield'      => 'todb',
			    'user_textarea'     => 'todb',
			    'user_integer'      => 'int',
			    'user_date'         => 'todb',
			    'user_language'     => 'todb',
			    'user_list'         => 'todb',
			    'user_checkbox'     => 'array',
			    'user_predefined'   => 'todb',
			    'user_country'      => 'todb',
			    'user_richtextarea' => 'todb',
			);

			$this->assertSame($expected, $target['_FIELD_TYPES']);

		}
		public function testGetFields()
		{
			$data = $this->ue->getFields();
			$this->assertArrayHasKey('text', $data);
		//	$this->assertCount(15, $data);

			$data = $this->ue->getFields(16);
			$this->assertArrayHasKey('radio', $data);
		//	$this->assertCount(3, $data);

			$data = $this->ue->getFields(17);
			$this->assertArrayHasKey('country', $data);
		//	$this->assertCount(1, $data);
		}
// Fixme needs to be reworked to ignore the struct_id.

		/**
		 * The signup form re-renders a refused signup with the visitor's raw posted value.
		 */
		public function testRenderElementShowsAPostedTextValueAsText()
		{
			$html = $this->ue->renderElement($this->ue->getFields()['text'], "O'Brien<b>");

			$this->assertStringNotContainsString("O'Brien<b>", $html);
			$this->assertStringContainsString("value='O&#039;Brien&lt;b&gt;'", $html);
		}

		public function textareaFields()
		{
			return array(
				'a textarea'      => array('textarea'),
				'a rich textarea' => array('richtextarea'),
			);
		}

		/**
		 * @dataProvider textareaFields
		 * @param string $name
		 */
		public function testRenderElementShowsAPostedTextareaValueAsText($name)
		{
			$html = $this->ue->renderElement($this->ue->getFields()[$name], 'Hi</textarea><b>');

			$this->assertStringNotContainsString('Hi</textarea><b>', $html);
			$this->assertStringContainsString('>Hi&lt;/textarea&gt;&lt;b&gt;</textarea>', $html);
		}

		public function choiceFields()
		{
			return array(
				'radio'    => array('radio', 'one|', '<b>Bold</b>'),
				'checkbox' => array('checkbox', '', '<b>Bold</b>'),
				'dropdown' => array('dropdown', '', 'Bold'),
			);
		}

		/**
		 * @dataProvider choiceFields
		 * @param string $name
		 * @param string $value
		 * @param string $shown
		 */
		public function testRenderElementShowsAChoiceWithoutScript($name, $value, $shown)
		{
			$struct = $this->haveFieldValues($name, $value.'<b>Bold</b><img src=&quot;x&quot; alt=&quot;a onerror=alert(1) b&quot;>');

			$html = preg_replace('/ value=(["\']).*?\1/s', '', $this->ue->renderElement($struct, ''));

			$this->assertStringContainsString($shown, $html);
			$this->assertStringNotContainsString('onerror=', $html);
		}

		public function testACheckboxFieldTakesTicksAndNotTheTextOfAList()
		{
			$this->assertSame(array('user_checkbox' => array('Red', 'O&#039;Brien')), $this->ue->sanitizeAll(array('user_checkbox' => array('Red', "O'Brien"))));

			foreach (array('Red', 'Red,Green', 'a: Red', 'a:1', '[1,2]', '') as $text)
			{
				$this->assertSame(array('user_checkbox' => $text), $this->ue->sanitizeAll(array('user_checkbox' => $text)), $text);
			}

			foreach (array(serialize(array(1, 2)), ' ' . serialize(array('Red')), 'a:0:{}', "\x01" . serialize(array('Red')), "a:\x0B1:\x1F{i:0;i:1;}", 'a:+1:{i:0;i:1;}') as $text)
			{
				$this->assertSame(array(), $this->ue->sanitizeAll(array('user_checkbox' => $text)), $text);
			}
		}

		/** Choices that look like numbers, each beside one it equals only loosely. */
		public function testACheckboxFieldTicksOnlyTheStoredChoices()
		{
			$choices = array('0', 'Red', '3', '3 or more', 'Tom &amp; Jerry', 'O&#039;Brien');
			$ticked = array('Red', '3 or more', "O'Brien");
			$struct = $this->haveFieldValues('checkbox', implode(',', $choices));

			$html = $this->ue->renderElement($struct, e107::serialize($ticked));

			$this->assertSame(3, substr_count($html, ' checked='));
			$this->assertSame(e107::getForm()->checkboxes('ue[user_checkbox][]', $choices, $ticked, array('useLabelValues' => 1)), $html);
		}

		public function testRenderElementKeepsAStoredEncodedValueAsItWas()
		{
			$html = $this->ue->renderElement($this->ue->getFields()['text'], 'O&#039;Brien &amp; co');

			$this->assertStringContainsString("value='O&#039;Brien &amp; co'", $html);
		}

		/**
		 * @return array[] the include text as stored, what a field prints of it, and what it takes from a new one
		 */
		public function includeTexts()
		{
			return array(
				'ordinary'             => array("class=&#039;tbox&#039; size=&#039;40&#039; maxlength=&#039;80&#039;", "class='tbox' size='40' maxlength='80'", true),
				'without quotes'       => array('size=40 required', 'size=40 required', true),
				'without a space'      => array("class='tbox'title='a = b'", "class='tbox'title='a = b'", true),
				'on two lines'         => array("class='tbox'\nsize='40'", "class='tbox' size='40'", true),
				'capitals and aria'    => array("CLASS='Tbox' aria-label='Town'", "CLASS='Tbox' aria-label='Town'", true),
				'mask and handler'     => array("class='tbox' onkeyup='this.value=this.value.trim()' data-mask='99-99'", "class='tbox' onkeyup='this.value=this.value.trim()' data-mask='99-99'", false),
				'another name'         => array('class=tbox dirname=other', 'class=tbox', false),
				'of other tags'        => array('id=a name=b type=c href=/d form=e formaction=/f is=g size=4', 'size=4', false),
				'dropped in between'   => array("lang=en other='x'size=4", 'lang=en size=4', false),
				'classes of scripts'   => array("class='tbox e-ajax Filter e-tip delete column tinyInsert sort-trigger' size=4", "class='tbox e-tip' size=4", false),
				'one class, a script\'s' => array('class=e-ajax size=4', 'size=4', false),
				'a class as reference' => array("class='tbox &#101;-ajax'", "class='tbox'", false),
				'parameters scripts look for' => array('data-toggle=modal data-bs-target=a data-loading-text=b data-type=switch data-provide=datepicker', 'data-provide=datepicker', false),
				'another data-provide' => array("data-provide='typeahead' data-mask='99-99'", "data-mask='99-99'", false),
				'a tag in the title'   => array("title=&#039;&lt;a href=/news.php&gt;News&lt;/a&gt;&#039; size=4", 'size=4', false),
				'a sign in the title'  => array("title=&#039;1 < 2&#039; size=4", "title='1 < 2' size=4", true),
				'open quote'           => array('class=tbox title=&quot;abc onfocus=1', 'class=tbox', false),
				'no value'             => array('size=4 title=', 'size=4', false),
				'end of the tag'       => array("size=4 > title='a'", 'size=4', false),
			);
		}

		/**
		 * @dataProvider includeTexts
		 * @param string $stored
		 * @param string $printed
		 * @param bool $taken
		 */
		public function testAnIncludeTextPrintsTheParametersOfAField($stored, $printed, $taken)
		{
			self::assertSame($printed, $this->ue->includeText($stored));
			self::assertSame($taken ? $printed : false, $this->ue->includeText($stored, true));
		}

		public function testAnIncludeTextInCapitalsIsReadTheSameWhateverTheLocale()
		{
			$stored = array("DATA-DISMISS=modal SIZE=4", "TITLE='&lt;I&gt;b' SIZE=4", "TITLE='b' SIZE=4", "class='FILTER E-TIP TINYINSERT tbox'");
			$restore = $this->withLocale(LC_CTYPE, self::TURKISH_LOCALE);

			try
			{
				$printed = array_map(array($this->ue, 'includeText'), $stored);
			}
			finally
			{
				$restore();
			}

			self::assertSame(array('SIZE=4', 'SIZE=4', "TITLE='b' SIZE=4", "class='E-TIP tbox'"), $printed);
		}

		/**
		 * @param string $type the constant of the field's type
		 * @param string $include
		 * @param string $values
		 * @param string $name
		 * @return string
		 */
		private function fieldWithIncludeText($type, $include, $values = '', $name = 'town')
		{
			return $this->ue->renderElement(array(
				'user_extended_struct_name'     => $name,
				'user_extended_struct_text'     => 'Town',
				'user_extended_struct_type'     => constant($type),
				'user_extended_struct_values'   => $values,
				'user_extended_struct_parms'    => $include.'^,^^,^^,^^,^^,^',
				'user_extended_struct_required' => 0,
			), '');
		}

		/**
		 * @param string $html
		 * @return DOMDocument
		 */
		private function page($html)
		{
			$page = new DOMDocument();
			$errors = libxml_use_internal_errors(true);
			$page->loadHTML('<!DOCTYPE html><meta charset="utf-8">'.$html);
			libxml_clear_errors();
			libxml_use_internal_errors($errors);

			return $page;
		}

		/**
		 * @return array
		 */
		public function fieldsWithIncludeText()
		{
			return array(
				'text'     => array('EUF_TEXT', '', 'input'),
				'number'   => array('EUF_INTEGER', '', 'input'),
				'dropdown' => array('EUF_DROPDOWN', 'one,two', 'select'),
				'list'     => array('EUF_PREDEFINED', 'timezones', 'select'),
				'db field' => array('EUF_DB_FIELD', 'core_media_cat,media_cat_id,media_cat_title,media_cat_order', 'select'),
				'textarea' => array('EUF_TEXTAREA', '', 'textarea'),
				'language' => array('EUF_LANGUAGE', '', 'select'),
			);
		}

		/**
		 * @dataProvider fieldsWithIncludeText
		 * @param string $type the constant of the field's type
		 * @param string $values
		 * @param string $tag
		 */
		public function testAFieldKeepsItsOwnNameAndIdBesideItsIncludeText($type, $values, $tag)
		{
			$html = $this->fieldWithIncludeText($type, "class='wide' lang=en id=other name=other dirname=other href=/news.php", $values);
			$field = $this->page($html)->getElementsByTagName($tag)->item(0);

			self::assertSame('ue[user_town]', $field->getAttribute('name'));
			self::assertSame('ue-user-town', $field->getAttribute('id'));
			self::assertSame('wide', $field->getAttribute('class'));
			self::assertSame('en', $field->getAttribute('lang'));
			self::assertFalse($field->hasAttribute('dirname'));
			self::assertFalse($field->hasAttribute('href'));
		}

		public function testAFieldWhoseIncludeTextWasCutLeavesTheNextOneWhole()
		{
			$html = $this->fieldWithIncludeText('EUF_TEXT', 'class=tbox title=&quot;abc').$this->fieldWithIncludeText('EUF_TEXT', "class=tbox lang='\" size=9 x=\"'", '', 'street');
			$fields = $this->page($html)->getElementsByTagName('input');

			self::assertSame(2, $fields->length);
			self::assertSame('ue[user_street]', $fields->item(1)->getAttribute('name'));
			self::assertFalse($fields->item(0)->hasAttribute('title'));
			self::assertFalse($fields->item(0)->hasAttribute('size'));
			self::assertFalse($fields->item(1)->hasAttribute('size'));
		}
	}
