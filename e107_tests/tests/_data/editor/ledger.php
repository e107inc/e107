<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Where HugeRTE 1.0.15 would save something other than TinyMCE 4.9.11 does, by the fixture of corpus.php or the action the difference shows in; a key with no entry is one where both save the same.
 *
 * hugerte: what HugeRTE would save, exactly.
 * serialisation_only: whether what e107 stores after an edited save is the same text under both engines but for how it is written.
 * reason: the engine behaviour behind the difference, with its source in the unminified packages tinymce@4.9.11 and hugerte@1.0.15.
 */

return array(
	'video' => array(
		'hugerte' => <<<'HUGERTE'
[html]<div class="video-responsive"><iframe width="560" height="315" style="background-size: 100%; background-image: url('https://i1.ytimg.com/vi/dQw4w9WgXcQ/mqdefault.jpg'); border: 0px;" class="embed-responsive-item" src="//www.youtube.com/embed/dQw4w9WgXcQ?" allowfullscreen="allowfullscreen"></iframe></div>[/html]
HUGERTE
		,
		'serialisation_only' => true,
		'reason' => 'HugeRTE\'s sanitiser, which stays on, trims the blank the media manager leaves at the end of the class attribute (line 17468 of hugerte.js), so the element keeps the same class.',
	),
);
