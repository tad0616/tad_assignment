<?php
use Xmf\Request;
use XoopsModules\Tadtools\FancyBox;
use XoopsModules\Tadtools\SweetAlert2;
use XoopsModules\Tadtools\Utility;
/*-----------引入檔案區--------------*/
require_once __DIR__ . '/header.php';

$op    = Request::getString('op');
$assn  = Request::getInt('assn');
$asfsn = Request::getInt('asfsn');

// 下載檔案須在輸出頁面 HTML 之前處理，並檢查檢視權限
if ('download' === $op) {
    download_tad_assignment_file($asfsn);
    exit;
}

$xoopsOption['template_main'] = 'tad_assignment_index.tpl';
require_once XOOPS_ROOT_PATH . '/header.php';

/*-----------執行動作判斷區----------*/

switch ($op) {
    //刪除資料
    case 'delete_tad_assignment_file':
        delete_tad_assignment_file($asfsn);
        header("location: show.php?assn=$assn");
        exit;

    default:
        list_tad_assignment_menu();
        if (!empty($assn)) {
            list_tad_assignment_file($assn);
        }
        $op = 'tad_assignment_show';
        break;
}

/*-----------秀出結果區--------------*/
$xoopsTpl->assign('toolbar', Utility::toolbar_bootstrap($interface_menu, false, $interface_icon));
$xoopsTpl->assign('now_op', $op);
require_once XOOPS_ROOT_PATH . '/footer.php';

/*-----------function區--------------*/
//列出所有tad_assignment資料
function list_tad_assignment_menu()
{
    global $xoopsDB, $xoopsTpl;

    $sql    = 'SELECT `assn`, `title`, `uid`, `start_date` FROM `' . $xoopsDB->prefix('tad_assignment') . '` ORDER BY `start_date` DESC';
    $result = Utility::query($sql) or Utility::web_error($sql, __FILE__, __LINE__);

    $i       = 0;
    $alldata = [];
    while (list($assn, $title, $uid, $start_date) = $xoopsDB->fetchRow($result)) {
        $uid_name = \XoopsUser::getUnameFromId($uid, 1);
        if (empty($uid_name)) {
            $uid_name = \XoopsUser::getUnameFromId($uid, 0);
        }

        $alldata[$i]['assn']       = $assn;
        $alldata[$i]['title']      = $title;
        $alldata[$i]['uid_name']   = $uid_name;
        $alldata[$i]['start_date'] = !empty($start_date) ? date('Y-m-d H:i', xoops_getUserTimestamp((int) $start_date)) : '';
        $i++;
    }

    $xoopsTpl->assign('select_assn_all', $alldata);
}

//列出所有tad_assignment_file資料
function list_tad_assignment_file($assn = '')
{
    global $xoopsDB, $xoopsTpl, $xoTheme, $xoopsUser;
    $now_uid = $xoopsUser ? $xoopsUser->uid() : 0;
    $xoopsTpl->assign('now_uid', $now_uid);
    $DBV = get_tad_assignment($assn);
    if (empty($DBV)) {
        return;
    }
    foreach ($DBV as $k => $v) {
        $$k = $v;
        $xoopsTpl->assign($k, $v);
    }

    $sql    = 'SELECT * FROM `' . $xoopsDB->prefix('tad_assignment_file') . '` WHERE `assn`=? ORDER BY `up_time` DESC';
    $result = Utility::query($sql, 'i', [$assn]) or Utility::web_error($sql, __FILE__, __LINE__);

    $i    = 0;
    $data = [];
    while (false !== ($all = $xoopsDB->fetchArray($result))) {
        foreach ($all as $k => $v) {
            $$k           = $v;
            $data[$i][$k] = $v;
        }

        $show_name = (empty($show_name)) ? $author . _MD_TAD_ASSIGNMENT_UPLOAD_FILE : $show_name;
        $filepart  = explode('.', (string) $file_name);
        foreach ($filepart as $ff) {
            $sub_name = mb_strtolower($ff);
        }

        $data[$i]['sub_name']  = $sub_name;
        $data[$i]['is_image']  = in_array($sub_name, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'], true);
        $data[$i]['show_name'] = $show_name;

        $i++;
    }
    $xoopsTpl->assign('title', $title);
    $xoopsTpl->assign('assn', $assn);
    $xoopsTpl->assign('file_data', $data);

    $FancyBox = new FancyBox(".assignment_fancy_{$assn}");
    $FancyBox->render(false);

    if (!empty($_SESSION['tad_assignment_adm'])) {
        // 刪除改用 POST 送出，Token 放在 POST 內容中
        $token      = $GLOBALS['xoopsSecurity']->createToken();
        $SweetAlert = new SweetAlert2();
        $SweetAlert->setVar('method', 'post');
        $SweetAlert->render('delete_func', "show.php?op=delete_tad_assignment_file&assn={$assn}&XOOPS_TOKEN_REQUEST={$token}&asfsn=", 'asfsn');
    }
    $xoTheme->addStylesheet('modules/tadtools/css/iconize.css');
}

//刪除tad_assignment_file某筆資料資料
function delete_tad_assignment_file($asfsn = 0)
{
    global $xoopsDB;

    // 只有模組管理者可以刪除，且必須是帶有效 Token 的 POST
    if (empty($_SESSION['tad_assignment_adm'])) {
        redirect_header('show.php', 3, _NOPERM);
    }
    tad_assignment_check_post_token('show.php');

    $sql    = 'SELECT `assn`, `file_name` FROM `' . $xoopsDB->prefix('tad_assignment_file') . '` WHERE `asfsn`=?';
    $result = Utility::query($sql, 'i', [$asfsn]) or Utility::web_error($sql, __FILE__, __LINE__);
    $file   = $xoopsDB->fetchArray($result);
    if (empty($file)) {
        return;
    }

    $filepart = explode('.', (string) $file['file_name']);
    $raw_ext  = '';
    foreach ($filepart as $ff) {
        $raw_ext = $ff;
    }
    $sub_name = mb_strtolower($raw_ext);

    // 優先刪除小寫副檔名，若不存在則回退檢查原始大小寫副檔名（相容舊檔）
    $file_path = _TAD_ASSIGNMENT_UPLOAD_DIR . (int) $file['assn'] . '/' . (int) $asfsn . '.' . basename($sub_name);
    if (!is_file($file_path) && $raw_ext !== $sub_name) {
        $file_path = _TAD_ASSIGNMENT_UPLOAD_DIR . (int) $file['assn'] . '/' . (int) $asfsn . '.' . basename($raw_ext);
    }
    if (is_file($file_path)) {
        unlink($file_path);
    }

    $sql = 'DELETE FROM `' . $xoopsDB->prefix('tad_assignment_file') . '` WHERE `asfsn`=?';
    Utility::query($sql, 'i', [$asfsn]) or Utility::web_error($sql, __FILE__, __LINE__);

}

// 經權限檢查後下載繳交檔案（避免不展示的作業被猜測網址直接下載）
function download_tad_assignment_file($asfsn = 0)
{
    global $xoopsDB, $xoopsUser, $xoopsLogger;
    $asfsn = (int) $asfsn;
    if ($asfsn <= 0) {
        redirect_header('show.php', 3, _NOPERM);
    }

    $sql    = 'SELECT `asfsn`, `assn`, `file_name` FROM `' . $xoopsDB->prefix('tad_assignment_file') . '` WHERE `asfsn`=?';
    $result = Utility::query($sql, 'i', [$asfsn]) or Utility::web_error($sql, __FILE__, __LINE__);
    $file   = $xoopsDB->fetchArray($result);
    if (empty($file)) {
        redirect_header('show.php', 3, _NOPERM);
    }

    $assignment = get_tad_assignment((int) $file['assn']);
    if (empty($assignment)) {
        redirect_header('show.php', 3, _NOPERM);
    }

    $now_uid  = $xoopsUser ? (int) $xoopsUser->uid() : 0;
    $is_admin = !empty($_SESSION['tad_assignment_adm']);
    $is_owner = $now_uid > 0 && (int) $assignment['uid'] === $now_uid;
    if ('1' !== (string) $assignment['show'] && !$is_admin && !$is_owner) {
        redirect_header('show.php?assn=' . (int) $file['assn'], 3, _NOPERM);
    }

    $raw_ext  = pathinfo((string) $file['file_name'], PATHINFO_EXTENSION);
    $sub_name = strtolower($raw_ext);
    $base_dir = realpath(_TAD_ASSIGNMENT_UPLOAD_DIR);
    $candidate = _TAD_ASSIGNMENT_UPLOAD_DIR . (int) $file['assn'] . '/' . $asfsn . '.' . basename($sub_name);
    if (!is_file($candidate) && $raw_ext !== $sub_name) {
        $candidate = _TAD_ASSIGNMENT_UPLOAD_DIR . (int) $file['assn'] . '/' . $asfsn . '.' . basename($raw_ext);
    }
    $real_path = realpath($candidate);
    if (false === $base_dir || false === $real_path || 0 !== strpos($real_path, $base_dir . DIRECTORY_SEPARATOR) || !is_file($real_path)) {
        redirect_header('show.php?assn=' . (int) $file['assn'], 3, _MD_TAD_ASSIGNMENT_CLOSED);
    }

    if (isset($xoopsLogger) && is_object($xoopsLogger)) {
        $xoopsLogger->activated = false;
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    // 僅針對安全的圖片與 PDF 允許 inline 預覽，其餘強制 attachment 下載以防範瀏覽器執行腳本
    $safe_inline_mimes = [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'gif'  => 'image/gif',
        'webp' => 'image/webp',
        'bmp'  => 'image/bmp',
        'pdf'  => 'application/pdf',
    ];
    if (isset($safe_inline_mimes[$sub_name])) {
        $content_type = $safe_inline_mimes[$sub_name];
        $disposition  = 'inline';
    } else {
        $content_type = 'application/octet-stream';
        $disposition  = 'attachment';
    }

    $download_name = basename((string) $file['file_name']);
    $download_name = str_replace(["\r", "\n", '"'], '', $download_name);
    if ('' === $download_name) {
        $download_name = $asfsn . ($sub_name !== '' ? '.' . $sub_name : '');
    }

    header('X-Content-Type-Options: nosniff');
    header('Content-Type: ' . $content_type);
    header('Content-Length: ' . filesize($real_path));
    header('Content-Disposition: ' . $disposition . '; filename="' . $download_name . '"; filename*=UTF-8\'\'' . rawurlencode($download_name));
    readfile($real_path);
}
