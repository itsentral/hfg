<?php defined('BASEPATH') || exit('No direct script access allowed');

// Call inside the workflow transaction. PO edit and DP creation lock the same PO first.
function dp_lock_invoice($db, $invoiceId, $poNumber)
{
    $invoice = $db->query("SELECT r.*, p.status AS po_status, t.status_bayar
        FROM tr_receive_invoice r
        JOIN tr_purchase_order p ON p.no_po = r.no_po
        JOIN tr_top_po t ON t.id = r.id_top AND t.no_po = r.no_po
            AND t.group_top = 76 AND t.nilai = r.nilai_invoice
        WHERE r.id = ? AND r.no_po = ? AND r.tipe = 'dp' FOR UPDATE",
        [$invoiceId, $poNumber])->row_array();
    if (!$invoice) {
        throw new DomainException('The DP invoice has no matching payment term. Check the PO and invoice.');
    }
    dp_check_duplicate($db, $poNumber, $invoice['id_top'], $invoice['nomor_invoice'],
        $invoice['currency'], $invoice['nilai_invoice'], $invoiceId);
    return $invoice;
}

function dp_check_duplicate($db, $poNumber, $term, $number, $currency, $amount, $exclude = 0)
{
    $duplicate = $db->query("SELECT id FROM tr_receive_invoice
        WHERE no_po = ? AND tipe = 'dp' AND id <> ?
          AND (id_top = ? OR (LOWER(TRIM(nomor_invoice)) = LOWER(TRIM(?))
             AND currency = ? AND nilai_invoice = ?)) LIMIT 1 FOR UPDATE",
        [$poNumber, $exclude, $term, $number, $currency, $amount])->row();
    if ($duplicate) {
        throw new DomainException('A DP invoice already exists for this term or the same PO, invoice number and amount.');
    }
}
