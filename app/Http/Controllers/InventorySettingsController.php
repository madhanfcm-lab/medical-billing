<?php

namespace App\Http\Controllers;

use App\Http\Requests\Inventory\SettingsRequest;
use App\Models\Setting;
use App\Services\InventoryStockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class InventorySettingsController extends Controller
{
    public function __construct(private readonly InventoryStockService $stock) {}

    public function edit(): View
    {
        return view('inventory.settings', ['allowNegative' => $this->stock->allowNegative(), 'days' => $this->stock->expiryWarningDays()]);
    }

    public function update(SettingsRequest $request): RedirectResponse
    {
        Setting::setMany([
            InventoryStockService::SETTING_ALLOW_NEGATIVE => $request->boolean('allow_negative') ? '1' : '0',
            InventoryStockService::SETTING_EXPIRY_DAYS => (string) $request->integer('expiry_days'),
        ]);

        return redirect()->route('inventory.settings.edit')->with('success', __('Stock settings saved.'));
    }
}
