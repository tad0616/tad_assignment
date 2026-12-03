<?php
use Xmf\Request;
use XoopsModules\Tadtools\SweetAlert2;
use XoopsModules\Tadtools\Utility;
/*-----------引入檔案區--------------*/
$xoopsOption['template_main'] = 'tad_assignment_admin.tpl';
require_once __DIR__ . '/header.php';
require_once dirname(__DIR__) . '/function.php';
/*-----------執行動作判斷區----------*/
$op   = Request::getString('op');
$assn = Request::getInt('assn');
$type = Request::getString('type');

switch ($op) {
    case 'add_type':
        $added_type = add_type();
        $query      = ($added_type !== '') ? '?t=' . urlencode($added_type) : '';
        header("location: {$_SERVER['PHP_SELF']}{$query}");
        exit;

    case 'del_type':
        del_type($type);
        header("location: {$_SERVER['PHP_SELF']}");
        exit;

    //預設動作
    default:
        add_type_form();
        $op = 'add_type_form';
        break;
}

/*-----------秀出結果區--------------*/
$xoTheme->addStylesheet('modules/tadtools/css/my-input.css');
$xoopsTpl->assign('now_op', $op);
require_once __DIR__ . '/footer.php';

/*-----------function區--------------*/

function add_type_form()
{
    global $xoopsDB, $xoopsTpl;

    $all    = [];
    $sql    = 'SELECT * FROM `' . $xoopsDB->prefix('tad_assignment_types') . '` ORDER BY `type`';
    $result = Utility::query($sql) or Utility::web_error($sql, __FILE__, __LINE__);

    $i      = 0;
    $added  = Request::getString('t', '', 'GET');
    while (list($type) = $xoopsDB->fetchRow($result)) {
        $safe_type           = htmlspecialchars($type, ENT_QUOTES, 'UTF-8');
        $all[$i]['type']     = ('' !== $added && $added === $type) ? "<b style='color:red;'>{$safe_type}</b>" : $safe_type;
        $all[$i]['raw_type'] = $type;
        $i++;

    }
    $xoopsTpl->assign('all', $all);
    $xoopsTpl->assign('token_form', $GLOBALS['xoopsSecurity']->getTokenHTML());

    // 刪除改用 POST 送出，Token 放在 POST 內容中
    $token      = $GLOBALS['xoopsSecurity']->createToken();
    $SweetAlert = new SweetAlert2();
    $SweetAlert->setVar('method', 'post');
    $SweetAlert->render('delete_type_func', "add_type.php?op=del_type&XOOPS_TOKEN_REQUEST={$token}&type=", 'ftype');
}

function is_valid_mime_type($type, $allow_wildcard = false)
{
    if (!is_string($type) || $type === '' || strlen($type) > 255) {
        return false;
    }

    $pattern = $allow_wildcard
        ? '/^[A-Za-z0-9_.+-]+\/(\*|[A-Za-z0-9_.+-]+)$/'
        : '/^[A-Za-z0-9_.+-]+\/[A-Za-z0-9_.+-]+$/';

    return (bool) preg_match($pattern, $type);
}

function add_type()
{
    global $xoopsDB;
    tad_assignment_check_post_token('add_type.php');

    if (
        empty($_FILES['file']['tmp_name']) ||
        !isset($_FILES['file']['error']) ||
        UPLOAD_ERR_OK !== (int) $_FILES['file']['error'] ||
        !is_uploaded_file($_FILES['file']['tmp_name'])
    ) {
        return '';
    }

    // 改於伺服器端偵測檔案實際 MIME 類型，不信任請求中的 Content-Type
    $mime_type = '';
    if (class_exists('finfo')) {
        $finfo    = new \finfo(FILEINFO_MIME_TYPE);
        $detected = $finfo->file($_FILES['file']['tmp_name']);
        if (is_string($detected)) {
            $mime_type = trim($detected);
        }
    } elseif (function_exists('mime_content_type')) {
        $detected = mime_content_type($_FILES['file']['tmp_name']);
        if (is_string($detected)) {
            $mime_type = trim($detected);
        }
    }

    if (!is_valid_mime_type($mime_type, false)) {
        return '';
    }

    $sql = 'REPLACE INTO `' . $xoopsDB->prefix('tad_assignment_types') . '` (`type`) VALUES (?)';
    Utility::query($sql, 's', [$mime_type]) or Utility::web_error($sql, __FILE__, __LINE__);

    mk_type();

    return $mime_type;
}

function del_type($type = '')
{
    global $xoopsDB;
    tad_assignment_check_post_token('add_type.php');
    $sql = 'DELETE FROM `' . $xoopsDB->prefix('tad_assignment_types') . '` WHERE `type`=?';
    Utility::query($sql, 's', [$type]) or Utility::web_error($sql, __FILE__, __LINE__);

    mk_type();
}

function mk_type()
{
    global $xoopsDB;
    $sql    = 'SELECT * FROM `' . $xoopsDB->prefix('tad_assignment_types') . '` ORDER BY `type`';
    $result = Utility::query($sql) or Utility::web_error($sql, __FILE__, __LINE__);

    $all = [];
    while (list($type) = $xoopsDB->fetchRow($result)) {
        if (is_valid_mime_type($type, true)) {
            $all[] = $type;
        }
    }

    // 改以 JSON 格式儲存，避免將設定寫入可執行的 PHP 檔案
    $json_file = XOOPS_ROOT_PATH . '/uploads/tad_assignment/allow_types.json';
    file_put_contents($json_file, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    // 若存在舊版 allow_types.php，予以移除以消除潛在風險
    $legacy_php = XOOPS_ROOT_PATH . '/uploads/tad_assignment/allow_types.php';
    if (file_exists($legacy_php)) {
        @unlink($legacy_php);
    }
}
