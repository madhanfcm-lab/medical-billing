<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Marketing\EnquiryRequest;
use App\Models\MarketingProduct;
use App\Services\SiteEnquiryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Receives the four public forms (contact, demo, pricing quotation, product enquiry) and saves each as an enquiry. */
class EnquiryController extends Controller
{
    public function store(EnquiryRequest $request, SiteEnquiryService $enquiries, ?string $slug = null): RedirectResponse
    {
        $form = $request->form();
        $back = match ($form) {
            'contact' => route('marketing.contact'),
            'demo' => route('marketing.demo'),
            'quote' => route('marketing.pricing.quote'),
            default => route('marketing.products.show', $slug ?? ''),
        };

        // A robot filled the hidden field: answer as if it worked and store nothing.
        if ($request->isRobot()) {
            return redirect($back)->with('enquiry_sent', true);
        }

        $data = $request->validated();
        unset($data['website_url']);
        $type = match ($form) {
            'contact' => ($data['topic'] ?? 'general') === 'sales' ? 'contact_sales' : 'general',
            'demo' => 'demo_request',
            'quote' => 'pricing_enquiry',
            default => 'product_enquiry',
        };
        if ($form === 'product') {
            $product = MarketingProduct::query()->shown()->where('slug', $slug)->firstOrFail();
            $data['product'] = $product->name;
            $data['subject'] = 'Enquiry about '.$product->name;
        }
        if ($form === 'demo') {
            $data['subject'] = 'Demo request';
            $data['product'] ??= 'Clinic Management Platform';
        }
        if ($form === 'quote') {
            $data['subject'] = 'Quotation request'.(! empty($data['plan']) ? ': '.$data['plan'] : '');
        }

        try {
            $enquiries->submit($type, $data, $form === 'product' ? 'product:'.$slug : $form);
        } catch (Throwable $e) {
            Log::error('Enquiry could not be saved', ['form' => $form, 'error' => $e->getMessage()]);

            return back()->withInput()->with('enquiry_failed', true);
        }

        return redirect($back)->with('enquiry_sent', true);
    }
}
