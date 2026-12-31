<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

/* 
 * @author CokesHome
 * @copyright Copyright (c) 2015, CokesHome
 * 
 * This is model class for table "users"
 */

class Users_model extends BF_Model
{
    /**
     * @var string  User Table Name
     */
    protected $table_name = 'users';
    protected $key        = 'id_user';

    /**
     * @var string Field name to use for the created time column in the DB table
     * if $set_created is enabled.
     */
    protected $created_field = 'created_on';

    /**
     * @var string Field name to use for the modified time column in the DB
     * table if $set_modified is enabled.
     */
    protected $modified_field = 'modified_on';

    /**
     * @var bool Set the created time automatically on a new record (if true)
     */
    protected $set_created = TRUE;

    /**
     * @var bool Set the modified time automatically on editing a record (if true)
     */
    protected $set_modified = false;

    /**
     * @var bool Enable/Disable soft deletes.
     * If false, the delete() method will perform a delete of that row.
     * If true, the value in $deleted_field will be set to 1.
     */
    protected $soft_deletes = TRUE;

    /**
     * @var string The type of date/time field used for $created_field and $modified_field.
     * Valid values are 'int', 'datetime', 'date'.
     */
    protected $date_format = 'datetime';
    //--------------------------------------------------------------------

    /**
     * @var bool If true, will log user id in $created_by_field, $modified_by_field,
     * and $deleted_by_field.
     */
    protected $log_user = false;

    /**
     * Function construct used to load some library, do some actions, etc.
     */
    public function __construct()
    {
        parent::__construct();
    }

    private function ada_kolom($kolom)
    {
        return $this->db->field_exists($kolom, $this->table_name);
    }

    /** Kolom yang dipakai untuk login. users.username tetap jadi kunci data transaksi. */
    public function kolom_login()
    {
        return $this->ada_kolom('login_name') ? 'login_name' : 'username';
    }

    public function cari_login($nama)
    {
        if ((string) $nama === '') {
            return false;
        }
        $kolom = $this->kolom_login();
        $user  = $this->find_by(array($kolom => $nama));
        if (!$user && $kolom === 'login_name') {
            $user = $this->find_by(array('username' => $nama, 'login_name' => null));
        }
        return $user;
    }

    /** Dicek ke username login dan username awal user lain, supaya riwayat tidak tertukar. */
    public function username_terpakai($nama, $kecuali = 0)
    {
        $this->db->from($this->table_name)->where('id_user <>', (int) $kecuali)
            ->group_start()->where('username', $nama);
        if ($this->kolom_login() === 'login_name') {
            $this->db->or_where('login_name', $nama);
        }
        return $this->db->group_end()->count_all_results() > 0;
    }

    public function email_terpakai($email, $kecuali = 0)
    {
        return $this->db->from($this->table_name)->where('id_user <>', (int) $kecuali)
            ->where('email', $email)->count_all_results() > 0;
    }

    public function hash_password($password)
    {
        return password_hash($password, PASSWORD_BCRYPT, array('cost' => 11));
    }

    /** Sama dengan password sekarang atau 2 password sebelumnya. */
    public function password_pernah_dipakai($user, $password)
    {
        $hash = array($user->password);
        if ($this->db->table_exists('user_password_history')) {
            $lama = $this->db->select('password')->where('id_user', $user->id_user)
                ->order_by('id', 'DESC')->limit(2)->get('user_password_history')->result();
            $hash = array_merge($hash, array_column($lama, 'password'));
        }
        foreach ($hash as $h) {
            if (password_verify($password, (string) $h)) {
                return true;
            }
        }
        return false;
    }

    /** $dari_admin: password sementara, user wajib menggantinya saat login berikutnya. */
    public function ganti_password($id, $password, $dari_admin = false)
    {
        $user = $this->db->get_where($this->table_name, array('id_user' => $id))->row();
        if (!$user) {
            return false;
        }
        $sekarang = date('Y-m-d H:i:s');
        $data     = array('password' => $this->hash_password($password));
        if ($this->ada_kolom('password_changed_at')) {
            $data['password_changed_at'] = $dari_admin ? null : $sekarang;
        }

        $this->db->trans_start();
        if ($user->password && $this->db->table_exists('user_password_history')) {
            $this->db->insert('user_password_history', array('id_user' => $id, 'password' => $user->password, 'created_on' => $sekarang));
        }
        $this->db->where('id_user', $id)->update($this->table_name, $data);
        $this->db->trans_complete();
        return $this->db->trans_status();
    }
}
