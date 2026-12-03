<?php
use Xmf\Request;
use XoopsModules\Tadtools\Utility;
defined('XOOPS_ROOT_PATH') || exit('Restricted access');
xoops_loadLanguage('main', 'tadtools');

define('_TAD_ASSIGNMENT_UPLOAD_DIR', XOOPS_ROOT_PATH . '/uploads/tad_assignment/');
define('_TAD_ASSIGNMENT_UPLOAD_URL', XOOPS_URL . '/uploads/tad_assignment/');

//以流水號取得某筆tad_assignment資料
function get_tad_assignment($assn = '')
{
    global $xoopsDB;
    if (empty($assn)) {
        return;
    }

    $sql = 'SELECT * FROM `' . $xoopsDB->prefix('tad_assignment') . '` WHERE `assn`=?';
    $result = Utility::query($sql, 'i', [$assn]) or Utility::web_error($sql, __FILE__, __LINE__);

    $data = $xoopsDB->fetchArray($result);

    return $data;
}

//會改變資料的動作只接受 POST，並驗證 XOOPS Token
function tad_assignment_check_post_token($redirect_url = 'index.php')
{
    if ('POST' !== Request::getMethod() || !$GLOBALS['xoopsSecurity']->check()) {
        $errors = $GLOBALS['xoopsSecurity']->getErrors();
        redirect_header($redirect_url, 3, $errors ? implode('<br>', $errors) : _NOPERM);
    }
}

