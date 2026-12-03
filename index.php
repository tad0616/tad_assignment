<?php
use Xmf\Request;
use XoopsModules\Tadtools\FormValidator;
use XoopsModules\Tadtools\Utility;

/*-----------引入檔案區--------------*/
$xoopsOption['template_main'] = 'tad_assignment_index.tpl';
require_once __DIR__ . '/header.php';
require_once XOOPS_ROOT_PATH . '/header.php';
/*-----------執行動作判斷區----------*/
$op   = Request::getString('op');
$assn = Request::getInt('assn');

switch ($op) {
    //新增資料
    case 'insert_tad_assignment_file':
        $assn = insert_tad_assignment_file();
        header("location: show.php?assn=$assn");
        exit;

    //預設動作
    default:
        if (!empty($assn)) {
            tad_assignment_file_form($assn);
            $op = 'tad_assignment_file_form';
        } else {
            list_tad_assignment_menu();
            $op = 'list_tad_assignment_menu';
        }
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
    $now    = time();
    $sql    = 'SELECT `assn`, `title`, `uid`, `start_date` FROM `' . $xoopsDB->prefix('tad_assignment') . '` WHERE `start_date` < ? AND `end_date` > ? ORDER BY `start_date` DESC';
    $result = Utility::query($sql, 'ii', [$now, $now]) or Utility::web_error($sql, __FILE__, __LINE__);

    $i    = 0;
    $data = [];
    while (list($assn, $title, $uid, $start_date) = $xoopsDB->fetchRow($result)) {
        $uid_name = \XoopsUser::getUnameFromId($uid, 1);
        if (empty($uid_name)) {
            $uid_name = \XoopsUser::getUnameFromId($uid, 0);
        }

        $data[$i]['assn']       = $assn;
        $data[$i]['title']      = $title;
        $data[$i]['uid_name']   = $uid_name;
        $data[$i]['start_date'] = !empty($start_date) ? date('Y-m-d H:i', xoops_getUserTimestamp((int) $start_date)) : '';
        $i++;
    }

    $xoopsTpl->assign('all', $data);
}

//tad_assignment_file編輯表單
function tad_assignment_file_form($assn = '')
{
    global $xoopsTpl;

    $DBV = get_tad_assignment($assn);
    if (empty($DBV) || !tad_assignment_is_open($DBV)) {
        redirect_header('index.php', 3, _MD_TAD_ASSIGNMENT_CLOSED);
    }
    foreach ($DBV as $k => $v) {
        $xoopsTpl->assign($k, $v);
    }

    $xoopsTpl->assign('note', nl2br(htmlspecialchars((string) $DBV['note'], ENT_QUOTES, 'UTF-8')));
    $xoopsTpl->assign('token_form', $GLOBALS['xoopsSecurity']->getTokenHTML());
    $FormValidator = new FormValidator("#myForm", false);
    $FormValidator->render('topLeft');
}

//新增資料到tad_assignment_file中
function insert_tad_assignment_file()
{
    global $xoopsDB, $xoopsUser;
    tad_assignment_check_post_token('index.php');
    if (empty($_FILES['file']['name'])) {
        redirect_header($_SERVER['PHP_SELF'], 3, _MD_TAD_ASSIGNMENT_NEED_FILE);
    }
    $assn       = Request::getInt('assn', 0, 'POST');
    $assignment = get_tad_assignment($assn);
    if (empty($assignment) || !tad_assignment_is_open($assignment)) {
        redirect_header('index.php', 3, _MD_TAD_ASSIGNMENT_CLOSED);
    }

    // 使用嚴格比較，避免數字字串被當成數值比較
    if (Request::getText('passwd', '', 'POST') !== (string) $assignment['passwd']) {
        redirect_header($_SERVER['PHP_SELF'], 3, _MD_ASSIGNMENT_WRONG_PASSWD);
    }
    $now    = date('Y-m-d H:i:s');
    $email  = $xoopsUser ? $xoopsUser->email() : Request::getText('email', '', 'POST');
    $email  = $email ? $email : '';
    $author = $xoopsUser ? $xoopsUser->name() : Request::getText('author', '', 'POST');
    $desc   = Request::getText('desc', '', 'POST');

    $sql = 'INSERT INTO `' . $xoopsDB->prefix('tad_assignment_file') . '` (`assn`, `my_passwd`, `show_name`, `desc`, `author`, `email`, `score`, `comment`, `up_time`) VALUES (?, ?, ?, ?, ?, ?, 0, "", ?)';
    Utility::query($sql, 'issssss', [$assn, '', (string) $author, $desc, (string) $author, $email, $now]) or Utility::web_error($sql, __FILE__, __LINE__);

    //取得最後新增資料的流水編號
    $asfsn = $xoopsDB->getInsertId();

    upload_file($asfsn, $assn);

    return $assn;
}

//上傳檔案
function upload_file($asfsn = '', $assn = '')
{
    global $xoopsDB, $xoopsModuleConfig;
    // 1.先做黑名單檢查（強制合併不可移除的危險副檔名清單）
    // 去除檔名結尾的空白與句點（Windows 存檔時會自動去除，可能繞過副檔名檢查）
    $origName = rtrim((string) ($_FILES['file']['name'] ?? ''), " .\t\r\n\0");
    $ext      = strtolower(trim(pathinfo($origName, PATHINFO_EXTENSION)));
    // 不可由偏好設定移除的基本危險副檔名（含可執行腳本與可能造成儲存型 XSS 的類型）
    $mandatory_forbidden = [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'pht', 'phar', 'phps',
        'js', 'mjs', 'sh', 'cgi', 'pl', 'asp', 'aspx', 'jsp', 'shtml', 'htaccess', 'htpasswd',
        'html', 'htm', 'xhtml', 'svg', 'svgz',
    ];
    $config_forbidden = !empty($xoopsModuleConfig['forbidden']) ? explode(';', (string) $xoopsModuleConfig['forbidden']) : [];
    // 去除空白並統一小寫，避免設定值含空白或大寫時比對失效
    $forbidden_ext = array_unique(array_merge(
        $mandatory_forbidden,
        array_filter(array_map(static function ($v) {
            return strtolower(trim($v));
        }, $config_forbidden), 'strlen')
    ));
    if (in_array($ext, $forbidden_ext, true)) {
        // 刪除黑名單上傳紀錄
        $sql = 'DELETE FROM `' . $xoopsDB->prefix('tad_assignment_file') . '`
                WHERE `asfsn` = ?';
        Utility::query($sql, 'i', [$asfsn]) or Utility::web_error($sql, __FILE__, __LINE__);

        // alert 並回上一頁
        redirect_header($_SERVER['PHP_SELF'], 3, sprintf(_MD_TAD_ASSIGNMENT_FORBIDDEN, htmlspecialchars($ext, ENT_QUOTES, 'UTF-8')));
    }

    // 2. 再載入上傳處理元件
    tad_assignment_ensure_upload_htaccess();
    require_once XOOPS_ROOT_PATH . '/modules/tadtools/upload/class.upload.php';
    set_time_limit(0);
    ini_set('memory_limit', '220M');
    $handle = new \Verot\Upload\Upload($_FILES['file'], 'zh_TW');
    if ($handle->uploaded) {
        $handle->file_safe_name = false;
        // 啟用 MIME 白名單驗證（讀取 allow_types.json 或資料表），並明確禁止危險 MIME
        $allowed_mimes = tad_assignment_get_allowed_mimes();
        if (!empty($allowed_mimes)) {
            $handle->mime_check = true;
            $handle->allowed    = $allowed_mimes;
        } else {
            $handle->mime_check = true;
        }
        $handle->forbidden = [
            'text/html',
            'application/xhtml+xml',
            'image/svg+xml',
            'application/x-httpd-php',
            'text/x-php',
            'application/x-php',
            'application/javascript',
            'text/javascript',
            'application/x-sh',
            'application/x-shellscript',
        ];
        $raw_ext = pathinfo($handle->file_src_name, PATHINFO_EXTENSION); // 取得原始副檔名
        $ext     = strtolower(trim($raw_ext, " .\t\r\n\0"));
        // 上傳元件處理後的副檔名也要再檢查一次，避免與前面檢查的檔名不一致
        if (in_array($ext, $forbidden_ext, true) || $raw_ext !== trim($raw_ext, " .\t\r\n\0")) {
            $sql = 'DELETE FROM `' . $xoopsDB->prefix('tad_assignment_file') . '` WHERE `asfsn` = ?';
            Utility::query($sql, 'i', [$asfsn]) or Utility::web_error($sql, __FILE__, __LINE__);
            redirect_header($_SERVER['PHP_SELF'], 3, sprintf(_MD_TAD_ASSIGNMENT_FORBIDDEN, htmlspecialchars($raw_ext, ENT_QUOTES, 'UTF-8')));
        }
        // 新上傳檔案統一以小寫副檔名存檔，避免 Linux 主機大小寫不一致
        $handle->file_new_name_ext  = $ext;
        $handle->auto_create_dir    = true;
        $handle->file_new_name_body = (int) $asfsn;
        $handle->process(_TAD_ASSIGNMENT_UPLOAD_DIR . (int) $assn . '/');
        $now = date('Y-m-d H:i:s');
        if ($handle->processed) {
            $handle->clean();
            $sql = 'UPDATE `' . $xoopsDB->prefix('tad_assignment_file') . '` SET `file_name`=?, `file_size`=?, `file_type`=?, `up_time`=? WHERE `asfsn`=?';
            Utility::query($sql, 'sissi', [$_FILES['file']['name'], $_FILES['file']['size'], $_FILES['file']['type'], $now, $asfsn]) or Utility::web_error($sql, __FILE__, __LINE__);

        } else {
            $sql = 'DELETE FROM `' . $xoopsDB->prefix('tad_assignment_file') . '`
                      WHERE `asfsn`=?';
            Utility::query($sql, 'i', [$asfsn]) or Utility::web_error($sql, __FILE__, __LINE__);

            redirect_header($_SERVER['PHP_SELF'], 3, 'Error:' . $handle->error);
        }
    }
}
