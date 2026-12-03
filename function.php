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

//判斷作業是否在開放繳交期間（統一以伺服器時間戳比較）
function tad_assignment_is_open($assignment)
{
    if (empty($assignment) || !is_array($assignment)) {
        return false;
    }
    $now   = time();
    $start = (int) ($assignment['start_date'] ?? 0);
    $end   = (int) ($assignment['end_date'] ?? 0);

    return $start < $now && $end > $now;
}

//取得允許上傳的 MIME 白名單（優先讀取 allow_types.json，不存在時改查資料表）
function tad_assignment_get_allowed_mimes()
{
    global $xoopsDB;

    $json_file = _TAD_ASSIGNMENT_UPLOAD_DIR . 'allow_types.json';
    if (is_file($json_file)) {
        $decoded = json_decode((string) file_get_contents($json_file), true);
        if (is_array($decoded) && !empty($decoded)) {
            return $decoded;
        }
    }

    $all    = [];
    $sql    = 'SELECT `type` FROM `' . $xoopsDB->prefix('tad_assignment_types') . '` ORDER BY `type`';
    $result = Utility::query($sql);
    if ($result) {
        while (list($type) = $xoopsDB->fetchRow($result)) {
            if (is_string($type) && $type !== '') {
                $all[] = $type;
            }
        }
    }

    return $all;
}

//確保上傳目錄具備 .htaccess 保護，防止未經權限檢查直接存取檔案
function tad_assignment_ensure_upload_htaccess()
{
    if (!is_dir(_TAD_ASSIGNMENT_UPLOAD_DIR)) {
        Utility::mk_dir(_TAD_ASSIGNMENT_UPLOAD_DIR);
    }
    $htaccess = _TAD_ASSIGNMENT_UPLOAD_DIR . '.htaccess';
    if (!is_file($htaccess)) {
        $rules = "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n";
        @file_put_contents($htaccess, $rules);
    }
}

//刪除作業時一併清理其繳交紀錄與上傳檔案
function tad_assignment_delete_assignment($assn = 0)
{
    global $xoopsDB;
    $assn = (int) $assn;
    if ($assn <= 0) {
        return;
    }

    // 刪除該作業所有繳交檔案紀錄
    $sql = 'DELETE FROM `' . $xoopsDB->prefix('tad_assignment_file') . '` WHERE `assn`=?';
    Utility::query($sql, 'i', [$assn]) or Utility::web_error($sql, __FILE__, __LINE__);

    // 清理該作業的上傳目錄（確認路徑位於上傳根目錄內）
    $base_dir = realpath(_TAD_ASSIGNMENT_UPLOAD_DIR);
    $assn_dir = realpath(_TAD_ASSIGNMENT_UPLOAD_DIR . $assn);
    if (false !== $base_dir && false !== $assn_dir && 0 === strpos($assn_dir, $base_dir . DIRECTORY_SEPARATOR)) {
        Utility::delete_directory($assn_dir);
    }

    // 刪除作業本身
    $sql = 'DELETE FROM `' . $xoopsDB->prefix('tad_assignment') . '` WHERE `assn`=?';
    Utility::query($sql, 'i', [$assn]) or Utility::web_error($sql, __FILE__, __LINE__);
}

