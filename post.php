<?php
use Xmf\Request;
use XoopsModules\Tadtools\FormValidator;
use XoopsModules\Tadtools\Utility;
/*-----------引入檔案區--------------*/
$xoopsOption['template_main'] = 'tad_assignment_index.tpl';
require_once __DIR__ . '/header.php';
require_once XOOPS_ROOT_PATH . '/header.php';

if (!array_intersect((array) $_SESSION['xoopsUserGroups'], (array) $xoopsModuleConfig['create_group'])) {
    redirect_header('index.php', 3, _MD_TAD_ASSIGNMENT_NO_PERM);
}
/*-----------執行動作判斷區----------*/
$op   = Request::getString('op');
$assn = Request::getInt('assn');

switch ($op) {
    //新增資料
    case 'insert_tad_assignment':
        insert_tad_assignment();
        header('location: index.php');
        exit;

    //輸入表格
    case 'tad_assignment_form':
        tad_assignment_form($assn);
        break;

    //更新資料
    case 'update_tad_assignment':
        update_tad_assignment($assn);
        header('location: index.php');
        exit;

    //預設動作
    default:
        tad_assignment_form($assn);
        $op = 'tad_assignment_form';
        break;
}

/*-----------秀出結果區--------------*/
$xoopsTpl->assign('toolbar', Utility::toolbar_bootstrap($interface_menu, false, $interface_icon));
$xoopsTpl->assign('now_op', $op);
require_once XOOPS_ROOT_PATH . '/footer.php';
/*-----------function區--------------*/

//tad_assignment編輯表單
function tad_assignment_form($assn = '')
{
    global $xoopsTpl, $xoTheme, $xoopsUser;
    //抓取預設值
    $DBV = !empty($assn) ? get_tad_assignment($assn) : [];

    //預設值設定

    $assn       = (!isset($DBV['assn'])) ? '' : $DBV['assn'];
    $title      = (!isset($DBV['title'])) ? '' : $DBV['title'];
    $passwd     = (!isset($DBV['passwd'])) ? '' : $DBV['passwd'];
    $start_date = empty($DBV['start_date']) ? date('Y-m-d H:i', xoops_getUserTimestamp(time())) : date('Y-m-d H:i', xoops_getUserTimestamp((int) $DBV['start_date']));
    $end_date   = empty($DBV['end_date']) ? date('Y-m-d H:i', xoops_getUserTimestamp(time() + 86400)) : date('Y-m-d H:i', xoops_getUserTimestamp((int) $DBV['end_date']));
    $note       = (!isset($DBV['note'])) ? '' : $DBV['note'];
    $uid        = (!isset($DBV['uid'])) ? '' : $DBV['uid'];
    $show       = (!isset($DBV['show'])) ? '1' : $DBV['show'];

    $now_uid = $xoopsUser ? $xoopsUser->uid() : 0;
    if (!empty($assn) && $uid != $now_uid && !$_SESSION['tad_assignment_adm']) {
        redirect_header('index.php', 3, _MD_TAD_ASSIGNMENT_NO_PERM);
    }

    $op = (empty($assn)) ? 'insert_tad_assignment' : 'update_tad_assignment';

    $xoopsTpl->assign('assn', $assn);
    $xoopsTpl->assign('title', $title);
    $xoopsTpl->assign('note', $note);
    $xoopsTpl->assign('passwd', $passwd);
    $xoopsTpl->assign('start_date', $start_date);
    $xoopsTpl->assign('end_date', $end_date);
    $xoopsTpl->assign('show', $show);
    $xoopsTpl->assign('op', $op);
    $xoopsTpl->assign('token_form', $GLOBALS['xoopsSecurity']->getTokenHTML());
    $xoTheme->addScript('modules/tadtools/My97DatePicker/WdatePicker.js');
    // $xoTheme->addStylesheet('modules/tadtools/css/font-awesome/css/font-awesome.css');
    $FormValidator = new FormValidator("#myForm", false);
    $FormValidator->render();
}

//新增資料到tad_assignment中
function insert_tad_assignment()
{
    global $xoopsDB, $xoopsUser;
    tad_assignment_check_post_token('post.php');
    $uid = $xoopsUser ? $xoopsUser->uid() : 0;
    list($start_date, $end_date) = get_tad_assignment_post_dates();
    $sql = 'INSERT INTO `' . $xoopsDB->prefix('tad_assignment') . '` (`title`, `passwd`, `start_date`, `end_date`, `note`, `uid`, `show`) VALUES (?, ?, ?, ?, ?, ?, ?)';
    Utility::query($sql, 'ssiisis', [Request::getText('title', '', 'POST'), Request::getText('passwd', '', 'POST'), $start_date, $end_date, Request::getText('note', '', 'POST'), $uid, get_tad_assignment_post_show()]) or Utility::web_error($sql, __FILE__, __LINE__);

    //取得最後新增資料的流水編號
    $assn = $xoopsDB->getInsertId();

    return $assn;
}

//更新tad_assignment某一筆資料
function update_tad_assignment($assn = '')
{
    global $xoopsDB, $xoopsUser;
    tad_assignment_check_post_token('post.php');
    $uid = $xoopsUser ? $xoopsUser->uid() : 0;

    // 伺服器端確認：只有建立者或模組管理者可以修改
    $DBV = get_tad_assignment($assn);
    if (empty($DBV) || ((int) $DBV['uid'] !== (int) $uid && empty($_SESSION['tad_assignment_adm']))) {
        redirect_header('index.php', 3, _MD_TAD_ASSIGNMENT_NO_PERM);
    }
    list($start_date, $end_date) = get_tad_assignment_post_dates();

    // 保留原建立者 uid，不因管理者修改而覆寫
    $sql = 'UPDATE `' . $xoopsDB->prefix('tad_assignment') . '` SET `title` = ?, `passwd` = ?, `start_date` = ?, `end_date` = ?, `note` = ?, `show` = ? WHERE `assn` = ?';
    Utility::query($sql, 'ssiissi', [
        Request::getText('title', '', 'POST'),
        Request::getText('passwd', '', 'POST'),
        $start_date,
        $end_date,
        Request::getText('note', '', 'POST'),
        get_tad_assignment_post_show(),
        $assn,
    ]) or Utility::web_error($sql, __FILE__, __LINE__);

    return $assn;
}

//取得並檢查表單送來的開始與截止時間（將使用者時區時間轉回伺服器時間戳儲存）
function get_tad_assignment_post_dates()
{
    global $xoopsUser;
    $start_date = strtotime(Request::getString('start_date', '', 'POST'));
    $end_date   = strtotime(Request::getString('end_date', '', 'POST'));
    if (false === $start_date || false === $end_date) {
        redirect_header('post.php', 3, _MD_TAD_ASSIGNMENT_DATE_ERROR);
    }

    $userTZ     = $xoopsUser ? (float) $xoopsUser->getVar('timezone_offset') : null;
    $start_date = (int) userTimeToServerTime($start_date, $userTZ);
    $end_date   = (int) userTimeToServerTime($end_date, $userTZ);

    return [$start_date, $end_date];
}

//取得是否展示的設定，只接受 1 或 0
function get_tad_assignment_post_show()
{
    return '0' === Request::getString('show', '1', 'POST') ? '0' : '1';
}
