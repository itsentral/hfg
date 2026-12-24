<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Asset_reference extends Admin_Controller
{
    private const MASTERS = [
        'ownership' => [
            'title' => 'Asset Ownership', 'permission' => 'Asset_Ownership',
            'table' => 'asset_branch', 'key' => 'id_branch', 'label' => 'nm_branch',
            'fields' => [
                'id_branch' => ['label' => 'ID Branch', 'length' => 5, 'type' => 'code'],
                'nm_branch' => ['label' => 'Nama Branch', 'length' => 100],
                'nm_alias' => ['label' => 'Nama Alias', 'length' => 100],
                'kode' => ['label' => 'Kode', 'length' => 5],
            ],
            'unique' => ['id_branch'],
        ],
        'tax_category' => [
            'title' => 'Asset Tax Category', 'permission' => 'Asset_Tax_Category',
            'table' => 'asset_category_pajak', 'key' => 'id', 'label' => 'nm_category',
            'fields' => [
                'nm_category' => ['label' => 'Nama Category', 'length' => 255],
                'jangka_waktu' => ['label' => 'Jangka Waktu (Tahun)', 'type' => 'years'],
            ],
            'unique' => ['nm_category'],
        ],
        'cost_center' => [
            'title' => 'Cost Center', 'permission' => 'Asset_Cost_Center',
            'table' => 'costcenter', 'key' => 'id', 'label' => 'nm_costcenter',
            'fields' => [
                'id_costcenter' => ['label' => 'ID Cost Center', 'length' => 7, 'type' => 'code'],
                'nm_costcenter' => ['label' => 'Nama Cost Center', 'length' => 100],
                'id_dept' => ['label' => 'Department', 'type' => 'department'],
            ],
            'unique' => ['id_costcenter'],
        ],
    ];

    public function __construct()
    {
        parent::__construct();
        $this->load->model('asset_reference/Asset_reference_model', 'reference');
    }

    public function ownership($action = null, $id = null)
    {
        $this->manage_reference('ownership', $action, $id);
    }

    public function tax_category($action = null, $id = null)
    {
        $this->manage_reference('tax_category', $action, $id);
    }

    public function cost_center($action = null, $id = null)
    {
        $this->manage_reference('cost_center', $action, $id);
    }

    private function manage_reference($type, $action, $id)
    {
        $master = self::MASTERS[$type];
        $route = 'asset_reference/' . $type;
        $this->auth->restrict($master['permission'] . '.View');
        $this->template->title($master['title']);

        $departments = $type === 'cost_center' ? $this->reference->departments() : [];
        $data = ['master' => $master, 'route' => $route, 'departments' => $departments];

        if ($action === null) {
            $data['rows'] = $this->reference->list_rows($master);
            $this->template->render('index', $data);
            return;
        }

        if ($action !== 'add' && $action !== 'edit') {
            show_404();
            return;
        }

        $editing = $action === 'edit';
        $this->auth->restrict($master['permission'] . ($editing ? '.Manage' : '.Add'), site_url($route));
        if ($editing && $master['key'] === 'id' && !ctype_digit((string) $id)) {
            show_404();
            return;
        }
        $old = $editing && $id !== null ? $this->reference->find($master, $id) : [];
        if ($editing && !$old) {
            show_404();
            return;
        }

        $values = $old;
        $values['status'] = $type === 'cost_center'
            ? (($old['deleted'] ?? 'N') === 'N' ? 'Y' : 'N')
            : ($old['status'] ?? 'Y');
        $error = '';
        if ($this->input->method() === 'post') {
            foreach ($master['fields'] as $field => $definition) {
                if ($editing && ($definition['type'] ?? '') === 'code') {
                    continue;
                }
                $value = $this->input->post($field);
                $values[$field] = is_string($value) ? trim($value) : '';
            }
            $status = $this->input->post('status');
            $values['status'] = is_string($status) ? $status : '';
            $error = $this->validate_reference($master, $values, $departments, $old);
            if ($error === '') {
                $record = array_intersect_key($values, $master['fields']);
                $record['status'] = $values['status'];
                $error = $this->reference->save($master, $record, $editing ? $id : null, $this->auth->user_name());
                if ($error === '') {
                    $this->session->set_flashdata('asset_reference_success', $master['title'] . ' berhasil disimpan.');
                    redirect($route);
                    return;
                }
            }
        }

        $data['values'] = $values;
        $data['editing'] = $editing;
        $data['form_route'] = $route . '/' . $action . ($editing ? '/' . rawurlencode((string) $id) : '');
        $data['error'] = $error;
        $this->template->render('form', $data);
    }

    private function validate_reference(array $master, array $values, array $departments, array $old)
    {
        foreach ($master['fields'] as $field => $definition) {
            $value = (string) ($values[$field] ?? '');
            $label = $definition['label'];
            if ($value === '') {
                return $label . ' wajib diisi.';
            }
            if (isset($definition['length']) && mb_strlen($value) > $definition['length']) {
                return $label . ' melebihi batas ' . $definition['length'] . ' karakter.';
            }
            switch ($definition['type'] ?? 'text') {
                case 'code':
                    if (!$old && (!preg_match('/\A[A-Za-z0-9_-]+\z/', $value) || $value === '0')) {
                        return $label . ' harus berupa kode yang valid.';
                    }
                    break;
                case 'years':
                    if (filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]) === false) {
                        return $label . ' harus berupa bilangan bulat yang valid.';
                    }
                    break;
                case 'department':
                    if ($value !== (string) ($old[$field] ?? '') && !isset($departments[$value])) {
                        return 'Pilih department yang aktif.';
                    }
                    break;
            }
        }
        return in_array($values['status'], ['Y', 'N'], true) ? '' : 'Pilih status yang valid.';
    }
}
