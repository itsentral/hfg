<?php
/*
 * Header khusus modul Accounting.
 * Menu navbar atas diambil dari config/accounting_menu.php ($acc_navbar).
 */
$acc_navbar  = isset($acc_navbar) && is_array($acc_navbar) ? $acc_navbar : array();
$acc_current = trim($this->uri->uri_string(), '/');
if ($acc_current === '') {
  $acc_current = 'accounting';
}

// Link dianggap aktif bila URI sama persis atau diawali link tsb. 'accounting' (dashboard) hanya aktif bila persis.
$acc_is_active = function ($link) use ($acc_current) {
  $link = trim((string) $link, '/');
  if ($link === '' || $link === '#') {
    return FALSE;
  }
  if ($link === 'accounting') {
    return $acc_current === 'accounting' || $acc_current === 'accounting/index';
  }
  return $acc_current === $link || strpos($acc_current, $link . '/') === 0;
};
?>
<!DOCTYPE html>
<html>

<head>
  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <title><?= isset($idt->nm_perusahaan) ? $idt->nm_perusahaan : 'not-set'; ?> | Accounting<?= isset($template['title']) ? ' - ' . $template['title'] : ''; ?></title>
  <link rel="shortcut icon" href="<?php echo base_url('assets/'); ?>images/importa.png" />
  <meta content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no" name="viewport">

  <link rel="stylesheet" href="<?= base_url('assets/dist/sweetalert.css'); ?>">
  <link rel="stylesheet" href="<?= base_url('assets/adminlte/bootstrap/css/bootstrap.min.css'); ?>">
  <link rel="stylesheet" href="<?= base_url('assets/plugins/font-awesome/css/font-awesome.min.css'); ?>">
  <link rel="stylesheet" href="<?= base_url('assets/plugins/ionicons/css/ionicons.min.css'); ?>">
  <link rel="stylesheet" href="<?= base_url('assets/plugins/select2/select2.min.css'); ?>">
  <link rel="stylesheet" href="<?= base_url('assets/adminlte/dist/css/AdminLTE.min.css'); ?>">
  <link rel="stylesheet" href="<?= base_url('assets/plugins/iCheck/all.css'); ?>">
  <link rel="stylesheet" href="<?= base_url('assets/adminlte/dist/css/skins/_all-skins.min.css'); ?>">
  <link rel="stylesheet" href="<?= base_url('assets/css/styles.css'); ?>">
  <link rel="stylesheet" href="<?= base_url('assets/plugins/datepicker/datepicker3.css'); ?>">
  <link rel="stylesheet" href="<?= base_url('assets/jquery-ui-1.12.1/jquery-ui.css'); ?>">
  <link rel="stylesheet" href="<?= base_url('assets/plugins/timepicker/bootstrap-timepicker.min.css'); ?>">
  <link rel="stylesheet" href="<?= base_url('assets/plugins/datetimepicker/bootstrap-datetimepicker.css'); ?>">
  <link rel="stylesheet" href="<?= base_url('assets/css/custom_ddr.css'); ?>">

  <script src="<?= base_url('assets/plugins/jQuery/jquery-2.2.3.min.js'); ?>"></script>
  <script src="<?= base_url('assets/plugins/daterangepicker/moment.min.js'); ?>"></script>
  <script src="<?= base_url('assets/plugins/datepicker/bootstrap-datepicker.js'); ?>"></script>
  <script src="<?= base_url('assets/jquery-ui-1.12.1/jquery-ui.js'); ?>"></script>
  <script src="<?= base_url('assets/dist/sweetalert.min.js'); ?>"></script>
  <script src="<?= base_url('assets/plugins/jqueryform/jquery.form.js'); ?>"></script>
  <script src="<?= base_url('assets/plugins/slimScroll/jquery.slimscroll.min.js'); ?>"></script>
  <script src="<?= base_url('assets/js/scripts.js'); ?>" type="text/javascript"></script>
  <script type="text/javascript">
    var baseurl = "<?= base_url(); ?>";
    var siteurl = "<?php echo site_url(); ?>";
    var base_url = siteurl;
    var active_controller = '<?php echo $this->uri->segment(1); ?>' + '/';
    var active_function = '<?php echo $this->uri->segment(2); ?>' + '/';
  </script>

  <style>
    thead { background-color: #175477; color: white; }

    /* ===== Navbar Accounting ===== */
    .main-header .navbar .acc-brand {
      float: left; padding: 15px 15px 15px 5px; color: #fff; font-size: 16px; font-weight: 600;
      border-right: 1px solid rgba(255, 255, 255, .2);
    }
    .main-header .navbar .acc-brand:hover { color: #fff; }
    .main-header .navbar .acc-topnav > li > a { padding: 15px 14px; }
    .main-header .navbar .acc-topnav > li.active > a,
    .main-header .navbar .acc-topnav > li.open > a { background: rgba(0, 0, 0, .15); }
    .acc-topnav .dropdown-menu { min-width: 230px; padding: 6px 0; border-top: 0; }
    .acc-topnav .dropdown-menu > li > a { padding: 6px 18px; color: #333; }
    .acc-topnav .dropdown-menu > li > a > i { width: 18px; color: #777; }
    .acc-topnav .dropdown-menu > li.active > a,
    .acc-topnav .dropdown-menu > li.active > a:hover { background: #3c8dbc; color: #fff; }
    .acc-topnav .dropdown-menu > li.active > a > i { color: #fff; }
    .acc-topnav .dropdown-header { font-weight: 700; text-transform: uppercase; color: #175477; font-size: 11px; padding: 8px 18px 4px; }

    @media (max-width: 767px) {
      .main-header .navbar .acc-brand { display: none; }
      .main-header .navbar .acc-topnav { float: left; margin: 0; }
      .main-header .navbar .acc-topnav > li { float: left; }
      .main-header .navbar .acc-topnav > li > a { padding: 15px 10px; }
      .main-header .navbar .acc-topnav > li > a .acc-label { display: none; }
      .main-header .navbar .acc-topnav .dropdown-menu { position: absolute; background: #fff; box-shadow: 0 6px 12px rgba(0, 0, 0, .175); }
    }
  </style>
</head>

<body class="hold-transition skin-blue sidebar-mini sidebar-collapse fixed">
  <div class="ajax_loader">
    <img src="<?php echo base_url('assets/images/ajax_loader.gif'); ?>">
  </div>
  <div class="wrapper">

    <header class="main-header">
      <a href="<?= site_url(); ?>" class="logo">
        <span class="logo-mini"><b>M</b></span>
        <span class="logo-lg"><b><?= isset($idt->nm_perusahaan) ? $idt->nm_perusahaan : 'not-set'; ?></b></span>
      </a>

      <nav class="navbar navbar-static-top" role="navigation">
        <a href="#" class="sidebar-toggle" data-toggle="offcanvas" role="button">
          <span class="sr-only">Toggle navigation</span>
        </a>

        <a href="<?= site_url('accounting'); ?>" class="acc-brand"><i class="fa fa-calculator"></i> Accounting</a>

        <!-- Navbar menu accounting -->
        <ul class="nav navbar-nav acc-topnav">
          <?php foreach ($acc_navbar as $nav) : ?>
            <?php if (empty($nav['children'])) : ?>
              <li class="<?= $acc_is_active(isset($nav['link']) ? $nav['link'] : '') ? 'active' : ''; ?>">
                <a href="<?= site_url($nav['link']); ?>">
                  <i class="<?= html_escape($nav['icon']); ?>"></i> <span class="acc-label"><?= html_escape($nav['title']); ?></span>
                </a>
              </li>
            <?php else : ?>
              <?php
              $parent_active = FALSE;
              foreach ($nav['children'] as $child) {
                if (isset($child['link']) && $acc_is_active($child['link'])) {
                  $parent_active = TRUE;
                  break;
                }
              }
              ?>
              <li class="dropdown <?= $parent_active ? 'active' : ''; ?>">
                <a href="#" class="dropdown-toggle" data-toggle="dropdown">
                  <i class="<?= html_escape($nav['icon']); ?>"></i> <span class="acc-label"><?= html_escape($nav['title']); ?></span> <span class="caret"></span>
                </a>
                <ul class="dropdown-menu">
                  <?php foreach ($nav['children'] as $i => $child) : ?>
                    <?php if (isset($child['header'])) : ?>
                      <?php if ($i > 0) : ?><li role="separator" class="divider"></li><?php endif; ?>
                      <li class="dropdown-header"><?= html_escape($child['header']); ?></li>
                    <?php else : ?>
                      <li class="<?= $acc_is_active($child['link']) ? 'active' : ''; ?>">
                        <a href="<?= site_url($child['link']); ?>">
                          <i class="<?= html_escape(isset($child['icon']) ? $child['icon'] : 'fa fa-circle-o'); ?>"></i> <?= html_escape($child['title']); ?>
                        </a>
                      </li>
                    <?php endif; ?>
                  <?php endforeach; ?>
                </ul>
              </li>
            <?php endif; ?>
          <?php endforeach; ?>
        </ul>

        <!-- Navbar kanan (user) -->
        <div class="navbar-custom-menu">
          <ul class="nav navbar-nav">
            <li class="dropdown user user-menu">
              <a href="#" class="dropdown-toggle" data-toggle="dropdown">
                <img src="<?= (isset($userData->photo) && file_exists('assets/images/users/' . $userData->photo)) ? base_url('assets/images/users/' . $userData->photo) : base_url('assets/images/male-def.png'); ?>" class="user-image" alt="User Image">
                <span class="hidden-xs"><?php echo isset($userData->nm_lengkap) ? ucwords($userData->nm_lengkap) : $userData->username; ?></span>
              </a>
              <ul class="dropdown-menu">
                <li class="user-header">
                  <img src="<?= (isset($userData->photo) && file_exists('assets/images/users/' . $userData->photo)) ? base_url('assets/images/users/' . $userData->photo) : base_url('assets/images/male-def.png'); ?>" class="img-circle" alt="User Image">
                  <p>
                    <?= isset($userData->nm_lengkap) ? ucwords($userData->nm_lengkap) : $userData->username; ?> - <?= isset($userData->groups) ? $userData->groups : '-'; ?>
                    <small>Member since <?= isset($userData->created_on) ? date('M Y', strtotime($userData->created_on)) : '-'; ?></small>
                  </p>
                </li>
                <li class="user-footer">
                  <div class="pull-left">
                    <a href="#" class="btn btn-default btn-flat bg-green">Profile</a>
                  </div>
                  <div class="pull-right">
                    <a href="<?= site_url('users/logout'); ?>" class="btn btn-default btn-flat bg-red">Sign out</a>
                  </div>
                </li>
              </ul>
            </li>
          </ul>
        </div>
      </nav>
    </header>

    <!-- Sidebar utama tetap ada (diciutkan) untuk pindah ke modul lain -->
    <aside class="main-sidebar">
      <section class="sidebar">
        <?= $this->menu_generator->build_menus(); ?>
      </section>
    </aside>

    <div class="content-wrapper">
      <section class="content-header">
        <h1>
          <i class="<?= isset($template['page_icon']) ? $template['page_icon'] : 'fa fa-calculator'; ?>"></i>
          <?= isset($template['title']) ? $template['title'] : ''; ?>
        </h1>
        <ol class="breadcrumb">
          <li><a href="<?= site_url('accounting'); ?>"><i class="fa fa-calculator"></i> Accounting</a></li>
          <li class="active"><?= isset($template['title']) ? $template['title'] : ''; ?></li>
        </ol>
      </section>

      <section class="content">
