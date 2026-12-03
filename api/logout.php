<?php
require __DIR__.'/common.php';method('POST');$_SESSION=[];session_destroy();out(['message'=>'Вы вышли']);
