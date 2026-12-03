<?php
defined('XOOPS_ROOT_PATH') || exit('Restricted access');
use XoopsModules\Tadtools\Utility;
if (!class_exists('XoopsModules\Tadtools\Utility')) {
    require XOOPS_ROOT_PATH . '/modules/tadtools/preloads/autoloader.php';
}
//區塊主函式 (列出目前開放上傳的作業項目)
function tad_new_assignment($options)
{
    global $xoopsDB;
    $now = time();
    $sql = 'SELECT `assn`, `title`, `uid`, `start_date` FROM `' . $xoopsDB->prefix('tad_assignment') . '` WHERE `start_date` < ? AND `end_date` > ? ORDER BY `start_date` DESC';
    $result = Utility::query($sql, 'ii', [$now, $now]) or Utility::web_error($sql, __FILE__, __LINE__);

    $i = 0;
    $block = [];
    while (list($assn, $title, $uid, $start_date) = $xoopsDB->fetchRow($result)) {
        $uid_name = \XoopsUser::getUnameFromId($uid, 1);
        if (empty($uid_name)) {
            $uid_name = \XoopsUser::getUnameFromId($uid, 0);
        }

        $block[$i]['assn'] = $assn;
        $block[$i]['title'] = $title;
        $block[$i]['uid_name'] = $uid_name;
        $block[$i]['start_date'] = !empty($start_date) ? date('Y-m-d', xoops_getUserTimestamp((int) $start_date)) : '';
        $i++;
    }

    return $block;
}
