<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

/*
 * @author CokesHome
 * @copyright Copyright (c) 2015, CokesHome
 *
 * This is controller for Users Management
 */

class Setting extends Admin_Controller
{

    /**
     * Load the models, library, etc
     *
     *
     */

    //Permissions
    protected $viewPermission   = "Users.View";
    protected $addPermission    = "Users.Add";
    protected $managePermission = "Users.Manage";
    protected $deletePermission = "Users.Delete";

    public function __construct()
    {
        parent::__construct();
        $this->lang->load('users');
        $this->load->model(array(
            'users/users_model',
            'users/groups_model',
            'users/user_groups_model',
            'users/permissions_model',
            'users/user_permissions_model',
            'Cabang/Cabang_model',
        ));

        $this->template->page_icon('fa fa-users');
    }

    public function index()
    {
        $this->auth->restrict($this->viewPermission);

        if (isset($_POST['delete']) && has_permission($this->deletePermission)) {
            $checked = $this->input->post('checked');

            if (is_array($checked) && count($checked ?? [])) {
                $result = FALSE;
                $sukses = 0;
                foreach ($checked as $pid) {
                    $lama = $this->users_model->find((int) $pid);
                    // Akun utama dan akun sendiri tidak bisa dihapus dari sini.
                    $result = $lama && !password_dikecualikan($lama) && $lama->id_user != $this->auth->user_id()
                        && $this->users_model->delete((int) $pid);

                    if ($result) {
                        $keterangan = "SUKSES, hapus data user dengan ID : " . $pid;
                        $status     = 1;

                        $sukses++;
                    } else {
                        $keterangan = "GAGAL, hapus data user dengan ID : " . $pid;
                        $status     = 0;
                    }

                    $nm_hak_akses   = $this->deletePermission;
                    $kode_universal = $pid;
                    $jumlah         = 1;
                    $sql            = $this->db->last_query();

                    simpan_aktifitas($nm_hak_akses, $kode_universal, $keterangan, $jumlah, $sql, $status);
                    write_log('Users', 'Delete', 'Hapus user ' . ($result ? 'success' : 'failed') . ': ' . ($lama ? $lama->username : 'ID ' . (int) $pid), null, '', $status);
                }

                if ($sukses > 0) {
                    $this->template->set_message($sukses . ' ' . lang('users_del_success') . '.', 'success');
                } else {
                    $this->template->set_message(lang('users_del_fail') . $this->users_model->error, 'error');
                }
            } else {
                $this->template->set_message(lang('users_del_error'), 'error');
            }

            unset($_POST['delete']);
        }

        // Pagination
        $this->load->library('pagination');

        if (isset($_POST['table_search'])) {
            $search = isset($_POST['table_search']) ? $this->input->post('table_search') : '';
        } else {
            $search = isset($_GET['search']) ? $this->input->get('search') : '';
        }

        $filter = "";
        if ($search != "") {
            $filter = "?search=" . $search;
        }

        $search2 = $this->db->escape_str($search);

        $where = "users.deleted = 0 AND users.username <> 'json'
                    AND (`username` LIKE '%$search2%' ESCAPE '!'
                    OR `nm_lengkap` LIKE '%$search2%' ESCAPE '!'
                    OR `users`.`alamat` LIKE '%$search2%' ESCAPE '!'
                    OR `users`.`kota` LIKE '%$search2%' ESCAPE '!'
                    OR `users`.`hp` LIKE '%$search2%' ESCAPE '!'
                    OR `users`.`{$this->users_model->kolom_login()}` LIKE '%$search2%' ESCAPE '!'
                   )";

        $total = $this->users_model
            ->where($where)
            ->count_all();

        $offset = $this->input->get('per_page');

        $limit = $this->config->item('list_limit');

        $this->pager['base_url']            = current_url() . $filter;
        $this->pager['total_rows']          = $total;
        $this->pager['per_page']            = $limit;
        $this->pager['page_query_string']   = TRUE;

        $this->pagination->initialize($this->pager);

        $data = $this->users_model->select("users.*")
            ->where($where)
            ->order_by('nm_lengkap', 'ASC')
            ->limit($limit, $offset)->find_all();
        history("View users");
        $this->template->set('results', $data ?: []);
        $this->template->set('search', $search);

        $this->template->title(lang('users_manage_title'));
        $this->template->set("numb", $offset + 1);
        $this->template->render('list');
    }

    public function create()
    {
        $this->auth->restrict($this->addPermission);

        if (isset($_POST['save'])) {
            if ($this->save_user()) {
                $this->template->set_message(lang('users_create_success'), 'success');
                redirect('users/setting');
            }
        }

        $cabang = $this->Cabang_model->find_all();
        $department = $this->db->get_where('ms_department', array('deleted_date' => NULL))->result_array();
        $this->template->set('cabang', $cabang);
        $this->template->set('department', $department);
        $this->template->title(lang('users_new_title'));
        $this->template->page_icon('fa fa-user');
        $this->template->render('users_form');
    }

    public function edit($id = 0)
    {
        $this->auth->restrict($this->managePermission);

        if ($id == 0 || is_numeric($id) == FALSE) {
            $this->template->set_message(lang('users_invalid_id'), 'error');
            redirect('users/setting');
        }

        $this->batasi_akun_utama($id);

        if (isset($_POST['save'])) {
            if ($this->save_user("update", $id)) {
                $this->template->set_message(lang('users_edit_success'), 'success');
                redirect('users/setting');
            }
        }

        $data = $this->users_model->find($id);

        if ($data) {
            if ($data->deleted == 1) {
                $this->template->set_message(lang('users_already_deleted'), 'error');
                redirect('users/setting');
            }
        }

        $this->template->set('cabang', $this->Cabang_model->find_all());
        // Departemen lama tetap ditampilkan walau sudah dihapus dari master, supaya tidak hilang saat disimpan.
        $department = $this->db->where('deleted_date', NULL)->or_where('id', (string) $data->department_id)->get('ms_department')->result_array();
        $this->template->set('department', $department);
        $this->template->set('data', $data);
        $this->template->title(lang('users_edit_title'));
        $this->template->page_icon('fa fa-user');
        $this->template->render('users_form');
    }

    /** Akun utama hanya boleh diubah oleh pemiliknya, dan user harus ada. */
    private function batasi_akun_utama($id)
    {
        $user = $this->users_model->find((int) $id);
        if (!$user) {
            $this->template->set_message(lang('users_invalid_id'), 'error');
            redirect('users/setting');
        }
        if (password_dikecualikan($user) && $user->id_user != $this->auth->user_id()) {
            $this->template->set_message('Akun ini hanya bisa diubah oleh pemiliknya.', 'error');
            redirect('users/setting');
        }
    }

    public function reset_password()
    {
        if ($this->input->method() !== 'post' || !$this->input->is_ajax_request()) {
            redirect('users/setting');
        }
        if (!has_permission($this->managePermission)) {
            return $this->jawab_reset(FALSE, 'Anda tidak punya izin untuk me-reset password.');
        }

        $user = $this->users_model->find((int) $this->input->post('id_user'));
        if (!$user || $user->deleted == 1) {
            return $this->jawab_reset(FALSE, 'User tidak ditemukan.');
        }
        if ($alasan = $this->alasan_tidak_bisa_reset($user)) {
            return $this->jawab_reset(FALSE, $alasan);
        }

        $huruf = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789'; // tanpa 0 O 1 l I yang mirip
        do {
            $password = '';
            for ($i = 0; $i < 12; $i++) {
                $password .= $i === 6 ? '@#%!*'[random_int(0, 4)] : $huruf[random_int(0, strlen($huruf) - 1)];
            }
        } while (password_kurang($password));

        $sukses = $this->users_model->ganti_password($user->id_user, $password, TRUE);
        // Parameter SQL dikosongkan supaya hash password tidak ikut tercatat.
        write_log('Users', 'Reset Password', 'Reset password user ' . ($sukses ? 'success' : 'failed') . ': ' . $user->username . ' (ID ' . $user->id_user . ') oleh ' . $this->auth->user_name(), null, '', $sukses ? 1 : 0);

        if (!$sukses) {
            return $this->jawab_reset(FALSE, 'Password gagal di-reset. Silakan coba lagi.');
        }
        return $this->jawab_reset(TRUE, '', $password);
    }

    private function alasan_tidak_bisa_reset($user)
    {
        if (!property_exists($user, 'password_changed_at')) {
            return 'Reset password belum aktif di database ini.';
        }
        if (password_dikecualikan($user)) {
            return 'Password akun ini hanya bisa diganti lewat menu Profile.';
        }
        if ($user->id_user == $this->auth->user_id()) {
            return 'Untuk akun Anda sendiri, ganti password lewat menu Profile.';
        }
        return '';
    }

    private function jawab_reset($sukses, $pesan, $password = NULL)
    {
        $this->output->set_header('Cache-Control: no-store')
            ->set_content_type('application/json')
            ->set_output(json_encode(array('sukses' => $sukses, 'pesan' => $pesan, 'password' => $password)));
    }

    public function permission($id = 0)
    {
        $this->auth->restrict($this->managePermission);

        if ($id == 0 || is_numeric($id) == FALSE || $id == 1) {
            $this->template->set_message(lang('users_invalid_id'), 'error');
            redirect('users/setting');
        }

        $this->batasi_akun_utama($id);

        if (isset($_POST['save'])) {
            if ($this->save_permission($id)) {
                $this->template->set_message(lang('users_permission_edit_success'), 'success');
            }
        }

        //User data
        $data = $this->users_model->find($id);

        if ($data) {
            if ($data->deleted == 1) {
                $this->template->set_message(lang('users_already_deleted'), 'error');
                redirect('users/setting');
            }
        }
        //All Permission
        $permissions        = $this->db->select('a.*, b.title AS nama_menu, b.id')->order_by('b.order', 'asc')->join('menus b', 'a.id_permission=b.permission_id', 'left')->get_where('permissions a', array('status' => '1', 'parent_id' => '0'))->result_array();
        $permissions_detail = $this->db->select('a.*, b.title AS nama_menu, b.parent_id, b.id')->order_by('b.order', 'asc')->join('menus b', 'a.id_permission=b.permission_id', 'left')->get_where('permissions a', array('status' => '1', 'parent_id !=' => '0'))->result_array();
        $permissopn_action  = $this->db->order_by('id_permission', 'asc')->get_where('permissions', array('id_menu !=' => NULL))->result_array();
        $auth_permissions   = $this->get_auth_permission($id);


        $ArrPermissionDetail = [];
        foreach ($permissions_detail as $key => $value) {
            $ArrPermissionDetail[(string) ($value['parent_id'] ?? '')][] = $value;
        }

        $ArrActionPers = [];
        foreach ($permissopn_action as $key => $value) {
            $ArrActionPers[(string) ($value['id_menu'] ?? '')][] = $value;
        }

        // echo "<pre>";
        // print_r($ArrActionPers);
        // exit;

        $this->template->set('data', $data);
        // $this->template->set('header', $header);
        // $this->template->set('permissions', $rows);
        $this->template->set('permissions', $permissions);
        $this->template->set('ArrPermissionDetail', $ArrPermissionDetail);
        $this->template->set('ArrActionPers', $ArrActionPers);
        $this->template->set('auth_permissions', $auth_permissions);

        $this->template->title(lang('users_edit_perm_title'));
        $this->template->page_icon('fa fa-shield');
        $this->template->render('user_permissions');
    }

    protected function save_permission($id_user = 0)
    {
        if ($id_user == 0 || $id_user == "") {
            $this->template->set_message(lang('users_invalid_id'), 'error');
            return FALSE;
        }

        $id_permissions = $this->input->post('id_permissions');

        $insert_data = array();
        if ($id_permissions) {
            foreach ($id_permissions as $key => $idp) {
                $insert_data[] = array(
                    'id_user' => $id_user,
                    'id_permission' => $idp
                );
            }
        }

        //Delete Fisrt All Previous user permission
        $result = $this->user_permissions_model->delete_where(array('id_user' => $id_user));

        //Insert New one
        if ($insert_data) {
            $result = $this->user_permissions_model->insert_batch($insert_data);
        }

        if ($result === FALSE) {
            $this->template->set_message(lang('users_permission_edit_fail'), 'error');
            return FALSE;
        }

        unset($_POST['save']);

        return $result;
    }

    protected function get_auth_permission($id = 0)
    {
        $role_permissions = $this->users_model->select("permissions.*")
            ->join("user_groups", "users.id_user = user_groups.id_user")
            ->join("group_permissions", "user_groups.id_group = group_permissions.id_group")
            ->join("permissions", "group_permissions.id_permission = permissions.id_permission")
            ->where("users.id_user", $id)
            ->find_all();

        $user_permissions = $this->users_model->select("permissions.*")
            ->join("user_permissions", "users.id_user = user_permissions.id_user")
            ->join("permissions", "user_permissions.id_permission = permissions.id_permission")
            ->where("users.id_user", $id)
            ->find_all();

        $merge = array();
        if ($role_permissions) {
            foreach ($role_permissions as $key => $rp) {
                if (!isset($merge[$rp->id_permission])) {
                    $rp->is_role_permission = 1;
                    $merge[$rp->id_permission] = $rp;
                }
            }
        }

        if ($user_permissions) {
            foreach ($user_permissions as $key => $up) {
                if (!isset($merge[$up->id_permission])) {
                    $up->is_role_permission = 0;
                    $merge[$up->id_permission] = $up;
                }
            }
        }

        return $merge;
    }

    protected function save_user($type = 'insert', $id = 0)
    {
        $baru = $type == 'insert';
        $lama = NULL;
        if (!$baru) {
            $_POST['id_user'] = $id; // dipakai aturan unique
            $lama = $this->users_model->find($id);
        }

        $username   = trim((string) $this->input->post('username'));
        $password   = (string) $this->input->post('password');
        $isi_password = $password !== '' || (string) $this->input->post('re-password') !== '';

        $this->form_validation->set_rules('username', 'lang:users_username', 'trim|required|max_length[45]');
        if ($baru || $isi_password) {
            $this->form_validation->set_rules('password', 'lang:users_password', 'required');
            $this->form_validation->set_rules('re-password', 'lang:users_repassword', 'required|matches[password]');
        }

        $this->form_validation->set_rules('email', 'lang:users_email', 'required|valid_email|unique[users.email' . ($baru ? '' : ',users.id_user') . ']');
        $this->form_validation->set_rules('nm_lengkap', 'lang:users_nm_lengkap', 'required');
        $this->form_validation->set_rules('alamat', 'lang:users_alamat', 'required');
        $this->form_validation->set_rules('kota', 'lang:users_kota', 'required');
        $this->form_validation->set_rules('hp', 'lang:users_hp', 'required');
        $this->form_validation->set_rules('st_aktif', 'lang:users_st_aktif', 'required');

        if ($this->form_validation->run($this) === FALSE) {
            $this->template->set_message(validation_errors(), 'error');
            return FALSE;
        }

        $pesan = '';
        if ($baru || $username !== username_login($lama)) {
            if (!preg_match('/^[A-Za-z0-9._-]{3,45}$/', $username)) {
                $pesan = 'Username harus 3 sampai 45 karakter: huruf, angka, titik, garis bawah, atau strip, tanpa spasi.';
            } elseif ($this->users_model->username_terpakai($username, $id)) {
                $pesan = 'Username sudah dipakai user lain.';
            }
        }
        if ($pesan === '' && $isi_password) {
            // Password sendiri diganti lewat Profile, karena di sana password sekarang diperiksa.
            $pesan = !$baru && $id == $this->auth->user_id()
                ? 'Untuk akun Anda sendiri, ganti password lewat menu Profile.'
                : password_masalah($password, array($username, $baru ? '' : $lama->username));
        }
        if ($pesan !== '') {
            $this->template->set_message($pesan, 'error');
            return FALSE;
        }

        $data = array(
            'email'      => $this->input->post('email'),
            'nm_lengkap' => $this->input->post('nm_lengkap'),
            'alamat'     => $this->input->post('alamat'),
            'kota'       => $this->input->post('kota'),
            'hp'         => $this->input->post('hp'),
            'st_aktif'   => $this->input->post('st_aktif'),
        );
        // Kosong berarti tidak dipilih, jadi nilai lama dibiarkan.
        foreach (array('kdcab', 'department_id') as $kolom) {
            $nilai = (string) $this->input->post($kolom);
            if ($baru || $nilai !== '') {
                $data[$kolom] = $nilai;
            }
        }
        // users.username adalah kunci data transaksi: hanya diisi saat user dibuat.
        $kolom_login = $this->users_model->kolom_login();
        $data[$kolom_login] = $username;

        if ($baru) {
            $data['username'] = $username;
            $data['password'] = $this->users_model->hash_password($password);
            $data['ip']       = $this->input->ip_address();

            $result = $this->users_model->insert($data);
            write_log('Users', 'Add', 'Tambah user ' . ($result ? 'success' : 'failed') . ': ' . $username, array('user_baru' => $data), '', $result ? 1 : 0);
            if (!$result) {
                $this->template->set_message(lang('users_create_fail') . $this->users_model->error, 'error');
                return FALSE;
            }

            //Get Default user group
            $dt_group = $this->groups_model->find_by(array('st_default' => 1));
            if ($dt_group) {
                $this->user_groups_model->insert(array('id_user' => $result, 'id_group' => $dt_group->id_group));
            }
            return TRUE;
        }

        $this->db->trans_start();
        $result = $this->users_model->update($id, $data);
        if ($result && $isi_password) {
            $result = $this->users_model->ganti_password($id, $password, TRUE);
        }
        $this->db->trans_complete();
        $result = $result && $this->db->trans_status();

        $sebelum = array_intersect_key((array) $lama, $data);
        write_log('Users', 'Edit', 'Update user ' . ($result ? 'success' : 'failed') . ': ' . $lama->username . ($isi_password ? ' (password diganti admin)' : ''), array('old' => $sebelum, 'new' => array_merge($sebelum, $data)), '', $result ? 1 : 0);
        if (!$result) {
            $this->template->set_message(lang('users_edit_fail') . $this->users_model->error, 'error');
        }
        return $result;
    }

    public function default_select($val)
    {
        return $val == "" ? FALSE : TRUE;
    }

    public function getArray($table, $WHERE = array(), $keyArr = '', $valArr = '')
    {
        if ($WHERE) {
            $query = $this->db->get_where($table, $WHERE);
        } else {
            $query = $this->db->get($table);
        }
        $dataArr    = $query->result_array();

        if (!empty($keyArr)) {
            $Arr_Data    = array();
            foreach ($dataArr as $key => $val) {
                $nilai_id                    = $val[$keyArr];
                if (!empty($valArr)) {
                    $nilai_val                = $val[$valArr];
                    $Arr_Data[$nilai_id]    = $nilai_val;
                } else {
                    $Arr_Data[$nilai_id]    = $val;
                }
            }

            return $Arr_Data;
        } else {
            return $dataArr;
        }
    }
}
