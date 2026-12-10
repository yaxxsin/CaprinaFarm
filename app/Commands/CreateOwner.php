<?php

namespace App\Commands;

use App\Services\Activity;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/** Akun Owner pertama saat instalasi production. Pengguna lain dibuat Owner lewat menu Kelola Pengguna. */
class CreateOwner extends BaseCommand
{
    protected $group       = 'Caprina';
    protected $name        = 'caprina:owner';
    protected $description = 'Buat akun Owner pertama (hanya jika belum ada Owner).';
    protected $usage       = 'caprina:owner <email> "<nama lengkap>"';

    public function run(array $params)
    {
        $email = strtolower(trim((string) ($params[0] ?? '')));
        $name  = trim((string) ($params[1] ?? ''));
        if (! preg_match('/^[^@\s]+@[^@\s]+\.[^@\s]+$/', $email) || $name === '') {
            CLI::error('Pakai: php spark ' . $this->usage);

            return EXIT_ERROR;
        }
        $db = db_connect();
        if ($db->query("SELECT 1 FROM users u JOIN roles r ON r.id = u.role_id WHERE r.code = 'OWNER'")->getRow()) {
            CLI::error('Owner sudah ada. Tambah pengguna lewat menu Kelola Pengguna.');

            return EXIT_ERROR;
        }
        $temp = 'Cp' . bin2hex(random_bytes(6));
        $id   = (int) $db->query("INSERT INTO users (role_id, full_name, email, password_hash, must_change_password)
            VALUES ((SELECT id FROM roles WHERE code = 'OWNER'), ?, ?, ?, true) RETURNING id", [$name, $email, password_hash($temp, PASSWORD_DEFAULT)])->getRow()->id;
        Activity::log($id, 'CREATE', 'USER', $id, null, ['email' => $email, 'role' => 'OWNER']);
        CLI::write("Owner dibuat: {$email}. Kata sandi sementara (wajib diganti saat masuk pertama): {$temp}", 'green');

        return EXIT_SUCCESS;
    }
}
