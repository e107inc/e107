<?php

if (!defined('e107_INIT'))
{
	require_once("class2.php");
}
if(!defined('e_IFRAME'))
{
	define('e_IFRAME', true);
}
require_once(HEADERF);

class e_unsubscribe
{
	
	function __construct()
	{
		$mes = e107::getMessage();
		$frm = e107::getForm();
		$tp = e107::getParser();
		
	//	$this->simulation();
		
		$mailoutPlugins = e107::getConfig()->get('e_mailout_list');
		
		if(empty($_GET['id']))
		{
		    $this->invalidURL();
			return;	
		}
		
		$tmp = base64_decode($_GET['id']);

		parse_str($tmp,$data);
		$link = $data;

		$data['plugin'] = (!empty($data['plugin'])) ? $tp->filter($data['plugin'],'str') : '';


		$data['email'] = (!empty($data['email'])) ? $tp->filter($data['email'],'email') : '';



		e107::getMessage()->addDebug(print_a($data,true));
		
		$plugin = vartrue($data['plugin'],false);

		
		if(empty($data) || !e107::isInstalled($plugin) || !in_array($plugin, $mailoutPlugins))
		{
			$this->invalidURL();
			return;
		}	

		if($plugin === 'user' && !$this->isSigned($link))
		{
			$this->signInToUnsubscribe();
			return;
		}

		$ml = e107::getAddon($plugin, 'e_mailout');

		if(!empty($data['userclass'])) // userclass unsubscribe.
		{
			$data['userclass'] = intval($data['userclass']);
			$listName = e107::getUserClass()->getName($data['userclass']);
		}
		else
		{
			$listName = $ml->mailerName;
		}

		if($ml->unsubscribe('check',$data) == false)
		{
			$this->invalidURL();
			return;
		}

		if(vartrue($_POST['remove']) && !empty($data))
		{
			if($ml->unsubscribe('process',$data)!=false)
			{
				$text = "<p><b>".$data['email']."</b> has been removed from ".$listName.".</p>";
				$mes->addSuccess($text);
			}
			else
			{
				$text = "<p>There was a problem when attempting to remove <b>".$data['email']."</b> from ".$listName.".</p>";
				$mes->addError($text);	
			}
			
			echo "<div class='container'>".$mes->render()."</div>";
			return;			
		}


		$text = "<p>We are very sorry for the inconvenience. <br />Please click the button below to remove <b>".$data['email']."</b> from <i>".$listName."</i>.</p>";
		$text .= $frm->open('unsub','post',e_REQUEST_URI);
		$text .= $frm->button('remove','Remove ','submit');
		$text .= $frm->close();

		$mes->setTitle('Unsubscribe',E_MESSAGE_INFO)->addInfo($text);

		echo "<div class='container'>".$mes->render()."</div>";
	}
	
	
	
	
	function simulation()
	{
		$row = array();
		$row['datestamp'] = time();
		$row['email'] = "test@test.com";
		$row['id']		= 23;
		
		$unsubscribe = array('date'=>$row['datestamp'],'email'=>$row['email'],'id'=>$row['id'],'plugin'=>'user');
				
		$urlQuery = http_build_query($unsubscribe,'','&');
		
		$_GET['id'] = base64_encode($urlQuery);	
		
		e107::getMessage()->addDebug("urlQuery = ".$urlQuery);
		//echo "urlQuery = ".$urlQuery."<br/>";
		
		e107::getMessage()->addDebug(e_SELF."?id=".$_GET['id']);
		
	}
	
	
	
	
	/**
	 * @param array $link the link's fields as it arrived
	 * @return bool whether the link carries this site's signature over all of its other fields
	 */
	private function isSigned(array $link)
	{
		$signature = varset($link['sig']);
		unset($link['sig']);

		$expected = $this->signer()->unsubscribeSignature($link);

		return is_string($signature) && $expected !== false && hash_equals($expected, $signature);
	}

	/**
	 * @return e107Email one set to PHP's mail()
	 */
	private function signer()
	{
		return new e107Email(array('mailer' => 'php'));
	}

	private function signInToUnsubscribe()
	{
		$settings = e107::getUser()->isUser() ? SITEURL.'usersettings.php' : e_LOGIN;

		$this->warn(str_replace(array('[', ']'), array("<a href='".$settings."'>", '</a>'), LAN_UNSUBSCRIBE_SIGN_IN));
	}

	function invalidURL()
	{
		$this->warn("Invalid URL");
	}

	/**
	 * @param string $text
	 */
	private function warn($text)
	{
		echo "<div class='container'>".e107::getMessage()->addWarning($text)->render()."</div>";
	}
	
	
}


new e_unsubscribe;


require_once(FOOTERF);



