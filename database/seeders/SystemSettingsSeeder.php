<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Setting;
use App\Models\SeniorManager;
use App\Models\StandardTerm;

class SystemSettingsSeeder extends Seeder
{
    public function run(): void
    {
        // Company Details
        Setting::set('company_name', 'Creative Kiwi', 'company');
        Setting::set('company_address_1', '291, Soloman Terrace,', 'company');
        Setting::set('company_address_2', 'Colombo 05, Sri Lanka.', 'company');
        Setting::set('company_phone', '+94 112 581 689', 'company');
        Setting::set('company_web', 'www.loops.lk', 'company');
        Setting::set('company_vat', '10246299 - 7000', 'company');

        // Brand Colors
        Setting::set('brand_pink', '#84cc16', 'branding');
        Setting::set('brand_purple', '#15803d', 'branding');
        Setting::set('brand_blue', '#e28a34', 'branding');
        Setting::set('brand_teal', '#10b981', 'branding');

        // Senior Managers
        SeniorManager::create(['name' => 'Manager A']);
        SeniorManager::create(['name' => 'Manager B']);

        // Standard Terms
        StandardTerm::create(['content' => 'Cheques to be drawn in favour of "Creative Kiwi Private Limited"']);
        StandardTerm::create(['content' => 'Account: Loops Digital (Pvt) Ltd, 039010231847, HNB Bambalapitiya.']);
    }
}
