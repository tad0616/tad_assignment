<?php
defined('XOOPS_ROOT_PATH') || exit('Restricted access');

use XoopsModules\Tadtools\Utility;
if (!class_exists('XoopsModules\Tadtools\Utility')) {
    require XOOPS_ROOT_PATH . '/modules/tadtools/preloads/autoloader.php';
}
function xoops_module_install_tad_assignment(&$module)
{
    $dir = XOOPS_ROOT_PATH . '/uploads/tad_assignment';
    Utility::mk_dir($dir);
    $htaccess = $dir . '/.htaccess';
    if (!is_file($htaccess)) {
        $rules = "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n";
        @file_put_contents($htaccess, $rules);
    }

    return true;
}
