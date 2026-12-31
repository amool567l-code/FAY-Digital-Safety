<?php
header('Location: fay-home-ui-v11.html' . (isset($_GET['demo']) && $_GET['demo']==='1' ? '?demo=1' : ''), true, 302);
exit;
