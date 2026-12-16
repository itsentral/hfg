<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Coa_expense extends Admin_Controller
{
    protected $viewPermission = 'Coa_expense.View';
    protected $addPermission = 'Coa_expense.Add';
    protected $managePermission = 'Coa_expense.Manage';
    protected $deletePermission = 'Coa_expense.Delete';

    const EXPENSE_TYPES = ['Expense', 'PR Department', 'Kasbon', 'Asset', 'Transport'];

    public function __construct()
    {
        parent::__construct();
        $this->load->model(['coa_expense/Coa_expense_model', 'all/All_model']);
        $this->template->title('Master COA');
    }

    public function index()
    {
        $this->auth->restrict($this->viewPermission);
        $this->template->set('results', $this->Coa_expense_model->GetList());
        $this->template->render('index');
    }

    public function create()
    {
        $this->auth->restrict($this->addPermission);
        $this->render_form([]);
    }

    public function edit($id)
    {
        $this->auth->restrict($this->managePermission);
        $row = $this->Coa_expense_model->GetData((int) $id);
        if (!$row) show_404();
        $this->render_form((array) $row);
    }

    private function account_options()
    {
        $accounts = $this->All_model->GetCoaCombo();
        unset($accounts[0]);
        return $accounts;
    }

    private function render_form(array $row, $error = '')
    {
        $accounts = $this->account_options();
        foreach (explode(';', (string) ($row['coa'] ?? '')) as $code) {
            if ($code !== '' && !isset($accounts[$code])) {
                $accounts[$code] = $code . ' (not in current COA master)';
            }
        }
        $this->template->set([
            'row' => $row,
            'expense_types' => array_unique(array_merge(self::EXPENSE_TYPES, array_filter([$row['jenis_pengeluaran'] ?? '']))),
            'accounts' => $accounts,
            'error' => $error,
        ]);
        $this->template->render('form');
    }

    public function save()
    {
        if ($this->input->method() !== 'post') show_404();
        $id = (int) $this->input->post('id');
        $editing = $id !== 0;
        $this->auth->restrict($editing ? $this->managePermission : $this->addPermission);
        $old = $editing ? $this->Coa_expense_model->GetData($id) : null;
        if ($editing && !$old) show_404();

        $type = trim((string) $this->input->post('jenis_pengeluaran'));
        $description = trim((string) $this->input->post('keterangan'));
        $submitted = $this->input->post('coa');
        $codes = is_array($submitted) ? array_values(array_unique(array_filter($submitted, 'is_string'))) : [];
        $row = ['jenis_pengeluaran' => $type, 'keterangan' => $description, 'coa' => implode(';', $codes)];

        $allowed = array_keys($this->account_options());
        $allowed = array_merge($allowed, array_filter(explode(';', (string) ($old->coa ?? ''))));
        $error = '';
        if (!in_array($type, self::EXPENSE_TYPES, true) && ($old->jenis_pengeluaran ?? null) !== $type) {
            $error = 'Select a valid expense type.';
        } elseif ($description === '' || mb_strlen($description) > 255) {
            $error = 'Enter a description of up to 255 characters.';
        } elseif (!$codes || array_diff($codes, $allowed) || strlen($row['coa']) > 3500) {
            $error = 'Select valid COA accounts. The combined account codes must fit within 3500 characters.';
        } elseif (($old->jenis_pengeluaran ?? null) !== $type && $this->Coa_expense_model->GetDataWithJenis($type)) {
            $error = 'This expense type already has a COA mapping. Edit the existing mapping.';
        }
        if ($error !== '') {
            $this->render_form(['id' => $id] + $row, $error);
            return;
        }

        $user = $this->auth->user_name();
        $now = date('Y-m-d H:i:s');
        if ($editing) {
            $update = $row + ['modified_by' => $user, 'modified_on' => $now];
            $saved = $this->db->update('coa_expense', $update, ['id' => $id]);
            $log = ['old' => (array) $old, 'new' => array_replace((array) $old, $update)];
        } else {
            $saved = $this->db->insert('coa_expense', $row + ['created_by' => $user, 'created_on' => $now]);
            $log = ['id' => $this->db->insert_id()] + $row;
        }
        write_log('Master COA', $editing ? 'Edit' : 'Add', 'Save COA mapping for ' . $type, $log, null, (int) $saved);
        if (!$saved) {
            $this->render_form(['id' => $id] + $row, 'Unable to save the COA mapping.');
            return;
        }
        $this->template->set_message('COA mapping saved.', 'success');
        redirect('coa_expense');
    }

    public function delete($id)
    {
        if ($this->input->method() !== 'post') show_404();
        $this->auth->restrict($this->deletePermission);
        $row = $this->Coa_expense_model->GetData((int) $id);
        if (!$row) show_404();
        $deleted = $this->Coa_expense_model->delete($row->id);
        write_log('Master COA', 'Delete', 'Delete COA mapping for ' . $row->jenis_pengeluaran, (array) $row, null, (int) $deleted);
        $this->template->set_message($deleted ? 'COA mapping deleted.' : 'Unable to delete the COA mapping.', $deleted ? 'success' : 'danger');
        redirect('coa_expense');
    }
}
