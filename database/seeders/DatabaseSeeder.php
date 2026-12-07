<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Meeting;
use App\Models\Member;
use App\Models\Saving;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        /*
        |--------------------------------------------------------------------------
        | Users
        |--------------------------------------------------------------------------
        */

        $users = [
            [
                'email' => 'admin@vikaarya07.my.id',
                'name' => 'Administrator',
                'role' => UserRole::Admin,
            ],
            [
                'email' => 'imam.wahid@vikaarya07.my.id',
                'name' => 'Imam Wahid Ardi Putro',
                'role' => UserRole::Supervisor,
            ],
            [
                'email' => 'hanyda.mayana@vikaarya07.my.id',
                'name' => 'Hanyda Mayana Gata Laguni',
                'role' => UserRole::Supervisor,
            ],
            [
                'email' => 'maghfirotul.jannah@vikaarya07.my.id',
                'name' => 'Maghfirotul Jannah',
                'role' => UserRole::Officer,
            ],
            [
                'email' => 'alkahfi.rizky@vikaarya07.my.id',
                'name' => 'Alkahfi Rizky Maulana Hasbiyanto',
                'role' => UserRole::Officer,
            ],
            [
                'email' => 'officer@vikaarya07.my.id',
                'name' => 'Officer Testing',
                'role' => UserRole::Officer,
            ],
        ];

        foreach ($users as $userData) {
            $user = User::firstOrNew([
                'email' => $userData['email'],
            ]);

            $user->name = $userData['name'];
            $user->role = $userData['role'];

            if (! $user->exists) {
                $user->password = Hash::make('password');
                $user->email_verified_at = Carbon::now();
            }

            $user->save();
        }

        /*
        |--------------------------------------------------------------------------
        | Meetings
        |--------------------------------------------------------------------------
        */

        $meetings = [
            [
                'meeting_date' => '2026-10-03 19:30:00',
                'place' => 'Room 1',
            ],
            [
                'meeting_date' => '2026-10-10 19:30:00',
                'place' => 'Room 2',
            ],
            [
                'meeting_date' => '2026-10-17 19:30:00',
                'place' => 'Room 3',
            ],
            [
                'meeting_date' => '2026-10-24 19:30:00',
                'place' => 'Room 4',
            ],
            [
                'meeting_date' => '2026-10-31 19:30:00',
                'place' => 'Room 5',
            ],
        ];

        foreach ($meetings as $meetingData) {
            Meeting::updateOrCreate(
                [
                    'meeting_date' => $meetingData['meeting_date'],
                    'place' => $meetingData['place'],
                ],
                [],
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Members
        |--------------------------------------------------------------------------
        */

        $members = [
            [
                'npk' => 'S001',
                'name' => 'Janggar',
                'email' => 'janggar@gmail.com',
                'phone' => '08512598592',
                'gender' => 'Male',
                'date_birth' => '2000-01-12',
                'date_join' => '2014-08-17',
                'status' => 'Active',
            ],
            [
                'npk' => 'S002',
                'name' => 'Wowo',
                'email' => 'wowo@gmail.com',
                'phone' => '08788994984',
                'gender' => 'Male',
                'date_birth' => '2002-02-02',
                'date_join' => '2016-08-17',
                'status' => 'Active',
            ],
            [
                'npk' => 'S003',
                'name' => 'Mulyono',
                'email' => 'mulyono@gmail.com',
                'phone' => '0817895984',
                'gender' => 'Male',
                'date_birth' => '1999-07-09',
                'date_join' => '2013-08-17',
                'status' => 'Active',
            ],
        ];

        foreach ($members as $memberData) {
            $npk = $memberData['npk'];

            Member::updateOrCreate(
                ['npk' => $npk],
                $memberData,
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Opening Balance
        |--------------------------------------------------------------------------
        |
        | Gunakan tanggal dan identitas tetap agar transaksi saldo awal
        | tidak dibuat berulang kali setiap seeder dijalankan.
        |
        */

        Saving::updateOrCreate(
            [
                'transaction_date' => '2026-09-05 00:00:00',
                'type' => 'Opening',
                'description' => 'Saldo Awal Kas',
            ],
            [
                'debit' => 5000000,
                'credit' => 0,
                'balance' => 5000000,
                'receivable' => 0,
                'amount' => 5000000,
            ],
        );
    }
}
