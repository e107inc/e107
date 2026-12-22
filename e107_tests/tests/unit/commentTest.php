<?php


	class commentTest extends \Codeception\Test\Unit
	{
		use \Test\HtmlAttributes;
		use \Test\PostClasses;

		/** @var comment */
		protected $cm;

		/** @var array */
		private $savedPrefs = array();

		protected function _before()
		{
			foreach(array('comments_icon', 'nested_comments') as $key)
			{
				$this->savedPrefs[$key] = e107::getConfig()->get($key);
			}

			e107::getDb()->truncate('comments');
			$path = codecept_data_dir().'comments/commentsSetup.xml';
			$result = e107::getXml()->e107Import($path);
			if(!empty($result['failed']))
			{
				$this->fail("Comment setup failed. ".print_r($result['failed'], true));
			}

			try
			{
				$this->cm = e107::getComment();
			}

			catch(Exception $e)
			{
				$this->assertTrue(false, $e->getMessage());
			}

		}

		protected function _after()
		{
			foreach($this->savedPrefs as $key => $value)
			{
				e107::getConfig()->set($key, $value);
			}
		}

		public function testRender()
		{
			$plugin = '_blank';
			$id     = 3;
			$subject = 'My blank item subject';
			$rate   = true;

			$result = $this->cm->render($plugin, $id, $subject, $rate);

			$this->assertIsString($result);

			$this->assertStringContainsString('e-comment-form',$result);

		}

		/**
		 * @dataProvider commentedTitles
		 * @param string $title   as stored
		 * @param string $written the hidden field's value as the form writes it
		 * @param string $read    that value as a browser reads and posts it
		 */
		public function testFormHoldsTheWholeTitle($title, $written, $read)
		{
			$form = $this->cm->form_comment('comment', '_blank', 3, $title, false, true);

			$this->assertStringContainsString("<input type='hidden' name='subject' value='".$written."'  />", $form);
			$this->assertSame(array($read), $this->attributesOf($form, "//input[@type='hidden'][@name='subject']/@value"));
		}

		public static function commentedTitles()
		{
			return array(
				'a title as the news form stores it' => array('It&#039;s &quot;The&quot; Best &amp; more', 'It&#039;s "The" Best &amp; more', 'It\'s "The" Best & more'),
				'a name from a social login'         => array("Miles O'Neill", 'Miles O&#039;Neill', "Miles O'Neill"),
				'a title written as HTML'            => array('[html]It&#039;s here[/html]', '[html]It&#039;s here[/html]', "[html]It's here[/html]"),
				'a name its column cut short'        => array('[html]It&#039;s longer[/htm', '[html]It&#039;s longer[/htm', "[html]It's longer[/htm"),
			);
		}

		public function testFormKeepsATitleThatNamesATagATextForWhoeverMayPostHtml()
		{
			foreach(array(e_UC_PUBLIC => 'Use &lt;b>', e_UC_NOBODY => 'Use <b>') as $class => $read)
			{
				$form = $this->withPostClasses($class, e_UC_NOBODY, function ()
				{
					return $this->cm->form_comment('comment', '_blank', 3, 'Use &lt;b&gt;', false, true);
				});

				$this->assertSame(array($read), $this->attributesOf($form, "//input[@type='hidden'][@name='subject']/@value"));
			}
		}

		public function testAReplyFormNamesTheCommentItAnswersByItsNumber()
		{
			e107::getDb()->update('comments', "comment_type = '0', comment_item_id = 1 WHERE comment_id = 2");

			$this->assertStringContainsString("<input type='hidden' name='pid' value='2' />", (string) $this->cm->replyComment('2 '));
		}

		public function testLoadNested()
		{
			$result = $this->cm->loadNested(55,'profile', 'desc');

			$this->assertNotempty($result['profile']);
			$this->assertCount(2, $result['profile'][2]);
			$this->assertCount(2, $result['profile'][4]);
		}

		public function testGetNested()
		{
			$this->cm->loadNested(55, 'profile', 'desc');

			$result = $this->cm->getNested(4, 'profile');

			$this->assertEquals('sub-red 1 child-1', $result[0]['comment_comment']);
			$this->assertEquals('sub-red 1 child-2', $result[1]['comment_comment']);

			$result = $this->cm->getNested(2, 'profile');

			$this->assertEquals('sub-red 2', $result[0]['comment_comment']);
			$this->assertEquals('sub-red 1', $result[1]['comment_comment']);

		}

		public function testGetCommentsIndentsEveryReplyOneLevelBelowItsParent()
		{
			e107::getConfig()->set('nested_comments', 1);

			$result = $this->cm->getComments('profile', 55, 0, array('action' => 'comment'));

			$this->assertSame(2, substr_count($result['comments'], 'offset-md-2'));
		}

		public function testGetCommentsShowsNoNewIconWithoutLastVisit()
		{
			global $NEWIMAGE;

			e107::getConfig()->set('comments_icon', 1)->set('nested_comments', 1);

			$result = $this->cm->getComments('profile', 55, 0, array('action' => 'comment', 'subject' => 'New Title'));

			$this->assertStringContainsString('sub-red 1 child-1', $result['comments']);
			$this->assertSame(IMAGE_nonew_comments, $NEWIMAGE);
		}


	}
