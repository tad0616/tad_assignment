<?php
defined('XOOPS_ROOT_PATH') || exit('Restricted access');

use XoopsModules\Tadtools\Utility;
use XoopsModules\Tad_assignment\Update;
if (!class_exists('XoopsModules\Tadtools\Utility')) {
    require XOOPS_ROOT_PATH . '/modules/tadtools/preloads/autoloader.php';
}
if (!class_exists('XoopsModules\Tad_assignment\Update')) {
    include dirname(__DIR__) . '/preloads/autoloader.php';
}
function xoops_module_update_tad_assignment(&$module, $old_version)
{
    global $xoopsDB;

    if (!Update::chk_chk1()) {
        Update::go_update1();
    }

    if (!Update::chk_chk2()) {
        Update::go_update2();
    }

    if (Update::chk_uid()) {
        Update::go_update_uid();
    }

    if (Update::chk_file_index()) {
        Update::go_update_file_index();
    }

    if (Update::chk_assignment_date_type()) {
        Update::go_update_assignment_date_type();
    }

    if (Update::chk_assignment_date_index()) {
        Update::go_update_assignment_date_index();
    }

    if (Update::chk_upload_htaccess()) {
        Update::go_update_upload_htaccess();
    }

    // 移除舊版可執行的 allow_types.php，避免升級後仍殘留潛在風險
    $legacy_allow_types = XOOPS_ROOT_PATH . '/uploads/tad_assignment/allow_types.php';
    if (is_file($legacy_allow_types)) {
        @unlink($legacy_allow_types);
    }

    $old_DateTime = XOOPS_ROOT_PATH . '/modules/tad_assignment/class/DateTime';
    if (is_dir($old_DateTime)) {
        Utility::delete_directory($old_DateTime);
    }

    return true;
}
