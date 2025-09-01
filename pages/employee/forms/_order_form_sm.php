<?php
if (!defined('ORDERS')) {
    http_response_code(403);
    exit('Direct access not permitted');
}

// load order form settings
// set initial cost in footer
// move save button down into fixed footer?
?>





<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
<input type="hidden" name="revision_of_order_id" value="<?= htmlspecialchars($revision_of_order_id ?? '') ?>">
<input type="hidden" name="tour_id" id="tour_id" value="<?= htmlspecialchars($tour_id ?? '') ?>">
<input type="hidden" name="venue_id" id="venue_id" value="<?= htmlspecialchars($venue_id ?? '') ?>">


<!-- Audio/Video Sections -->
<div id="static-motion-section" class="order-section">

    <!-- Due Date -->
    <div class="card mb-4 bg-dark">
        <div class="card-header bg-primary">
            <h4 class="mb-0">1. Due Date</h4>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6 col-12">
                    <div class="mb-3">
                        <label class="form-label">Needed By <span class="text-danger">*</span></label>
                        <input type="date" name="sm_needed_by" autocomplete="off" class="form-control" value="<?= htmlspecialchars($sm_needed_by ?? '') ?>" required style="width: 250px">
                    </div>
                </div>
                <div class="col-md-6 col-12">
                    <div class="mb-3">
                        <label class="form-check-label mx-2 text-danger" for="sm_order_rush"><br>
                            <input class="form-check-input" type="checkbox" value="1" id="sm_order_rush" name="sm_order_rush" data-invoice-cost="50.00">
                            <span class="mx-1">MAKE THIS A RUSH ORDER ($50)</span>
                        </label>
                    </div>
                </div>
            </div>
            <div class="row g-3">
                <div class="col-md-12 col-12">
                    <div class="mb-3">
                        <div class="alert alert-primary">
                            1 hour turnaround for Internet Rush orders from 9am – 5pm CST
                            <br>Standard orders begin processing at 1:30pm CST, with a 5pm cutoff. $50 service charge added for rush orders.
                            <br>Orders received after 5pm will be marked as Rush when needed for the same day.
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Delivery -->
    <div class="card mb-4 bg-dark">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">2. Delivery</h5>
        </div>
        <div class="card-body bg-dark text-white">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4 col-12">
                        <div class="mb-3">
                            <label class="form-label">Email <span class="text-danger">*</span></label>
                            <input type="text" name="sm_delivery_email" autocomplete="off" class="form-control" value="<?= htmlspecialchars($sm_delivery_email ?? '') ?>" required>
                        </div>
                    </div>
                    <div class="col-md-4 col-12">
                        <div class="mb-3">
                            <label class="form-label">Alt Email</label>
                            <input type="text" name="sm_delivery_email_alt" autocomplete="off" class="form-control" value="<?= htmlspecialchars($sm_delivery_email_alt ?? '') ?>">
                        </div>
                    </div>
                    <div class="col-md-4 col-12">
                        <div class="mb-3">
                            <label class="form-label">Purchase Order Number</label>
                            <input type="text" name="sm_po_number" autocomplete="off" class="form-control" value="<?= htmlspecialchars($sm_po_number ?? '') ?>">
                        </div>
                    </div>
                </div>
                <div class="row g-3">
                    <div class="col-md-12 col-12">
                        <div class="mb-3">
                            <label class="form-label">Additional Instructions</label><br>
                            <textarea name="sm_additional_delivery_instructions" rows="3" cols="50" class="form-control"><?= htmlspecialchars($sm_additional_delivery_instructions ?? '') ?></textarea>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Market Information -->
    <div class="card mb-4 bg-dark">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">3. Market Information</h5>
        </div>
        <div class="card-body bg-dark text-white">
            <div class="row g-3 mt-2">
                <div class="col-md-12 col-12">
                    <div class="mb-12">
                        <label class="form-label">
                            Headliner <span class="text-danger">*</span>
                            <button type="button" id="unlinkTourBtn" class="btn btn-sm btn-outline-warning ms-2 <?= empty($tour_id) ? 'd-none' : '' ?>">
                                Unlink Tour
                            </button>
                        </label><br>
                        <textarea name="sm_headliner" rows="3" cols="50" required class="form-control"><?= htmlspecialchars($sm_headliner ?? '') ?></textarea>
                        <div class="invalid-feedback">
                            Headliner is required
                         </div>
                    </div>
                </div>
            </div>
            <div class="row g-3 mt-1">
                <div class="col-md-12 col-12">
                    <div class="mb-12">
                        <label class="form-label">Support</label><br>
                        <textarea name="av_support" rows="3" cols="50" class="form-control"><?= htmlspecialchars($av_support ?? '') ?></textarea>
                    </div>
                </div>
            </div>
            <div class="row g-3 mt-2">
                <div class="col-md-12 col-12">
                    <div class="mb-12">
                        <button type="button" class="btn btn-outline-primary mb-3 me-2" data-bs-toggle="modal" data-bs-target="#tourModal">
                            <i class="fas fa-search"></i> Tour Lookup
                        </button>
                        <button type="button" class="btn btn-outline-primary mb-3 me-2" data-bs-toggle="modal" data-bs-target="#artistModal">
                            <i class="fas fa-search"></i> Artist Lookup
                        </button>
                        <small class="text-muted d-block mt-2">
                            <i class="fas fa-info-circle"></i>
                            Use Tour Lookup to fill both headliner and support, or Artist Lookup to add individual artists. For venue lookups, use the "Venue" button next to each market below.
                        </small>
                    </div>
                </div>
            </div>


            <div id="markets-container">
                <div class="market-block sm-market-multiplier mb-4">
                    <div class="row g-3 mt-1">
                        <div class="col-md-12 col-12">
                            <div class="mb-12 market-label fw-bold">PRIMARY MARKET</div><hr>
                        </div>
                    </div>
                    <div class="row g-3 mt-1">
                        <div class="col-md-4 col-12">
                            <div class="mb-12">
                                <label class="form-label">City <span class="text-danger">*</span></label><br>
                                <input type="text" name="sm_market[][market]" rows="3" cols="50" class="form-control" value="" required>
                                <div class="invalid-feedback">City/Market is required</div>
                            </div>
                        </div>
                        <div class="col-md-4 col-12">
                            <div class="mb-12">
                                <label class="form-label">Venue <span class="text-danger">*</span></label><br>
                                <input type="text" name="sm_market[][venue]" rows="3" cols="50" class="form-control" value="" required>
                                <div class="invalid-feedback">Venue is required</div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="mb-12">
                                <label class="form-label">Ticketing Link</label><br>
                                <input type="text" name="sm_market[][ticketing_link]" rows="3" cols="50" class="form-control" value="">
                            </div>
                        </div>
                        <div class="col-md-1">
                            <div class="mb-12">
                                <label class="form-label">&nbsp;</label><br>
                                <button type="button" class="btn btn-outline-secondary btn-sm venue-lookup-btn" data-bs-toggle="modal" data-bs-target="#venueModal">
                                    <i class="fas fa-search"></i> Venue
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="row g-3 mt-1">
                        <div class="row g-3 bg-dark border rounded">
                            <div class="sm-event-date-block col-md-12">
                                <div class="row g-3">
                                    <div class="col-md-12">
                                        <div class="mb-3">
                                            <label class="form-label">Show Date(s) <span class="text-danger">*</span></label>
                                            <div class="row g-2">
                                                <div class="col-md-4">
                                                    <input type="date" name="" class="form-control sm_date_picker" style="width: 100%;">
                                                    <small class="form-text text-muted">Select one or more dates</small>
                                                </div>
                                                <div class="col-md-8">
                                                    <input type="text" name="sm_markets[][show_dates][]" class="form-control sm_show_dates" placeholder="Selected dates will appear here">
                                                    <small class="form-text text-muted">Dates will be added separated by commas</small>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div> <!-- end market-block -->
            </div>
            <div class="row g-3">
                <div class="col-md-3 col-12">
                    <div class="mb-3">
                        <button type="button" id="sm-add-market-btn" class="btn btn-outline-primary">Add Another Market</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Static/Motion Asset Orders -->
    <div class="card mb-4 bg-dark">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">4. Static/Motion Asset Orders</h5>
        </div>

        <!-- single market -->
        <div class="card-body bg-dark text-white">
            <div class="row g-3">
                <div class="col-md-12 col-12">
                    <div class="mb-3">
                        <h3 class="text-light">SINGLE MARKET LICENSE PACKAGES</h3>
                        <div class="alert alert-primary">
                            North American Licensing Agreement: Single License art orders are approved for use in North America only within the market purchased from Bill Young Productions (BYP). By using this art, you agree not to distribute, modify or use this art in an unlicensed market. All materials are © Copyright 2025 BYP Bill Young Productions, Inc
                        </div>
                    </div>
                </div>
            </div>
            <div class="row g-3">
                <div class="col-md-12 col-12">
                    <div class="mb-3">
                        <input class="form-check-input" type="checkbox" value="1" id="sm_single_market_admat_set" name="sm_single_market_admat_set" data-invoice-cost="150.00" data-invoice-multiplier="sm-market-multiplier">
                        <label class="form-check-label mx-2" for="sm_single_market_admat_set">
                            <b class="text-secondary">Admat Set ($150 per Market)</b><br>
                            <span class="mx-4 text-white">Vertical, Horizontal & Square Admats • Template Files • 300 DPI</span><br>
                            <span class="mx-4 text-white">Artist Approved Style Guide</span>
                        </label>
                    </div>
                </div>
            </div>
            <!-- problem -->
            <div class="row g-3">
                <div class="col-md-12 col-12">
                    <div class="mb-3">
                        <div class="form-check d-flex align-items-start">
                            <input class="form-check-input" type="checkbox" value="1" id="sm_single_market_production_template_set" name="sm_single_market_production_template_set" data-invoice-cost="300.00" data-invoice-multiplier="sm-market-multiplier">
                            <label class="form-check-label ms-2" for="sm_single_market_production_template_set">
                                <b class="text-secondary">Production Template Set ($300 per Market)</b><br>
                                <span class="mx-4 text-white">3 Admats: Vertical, Horizontal & Square • Template Files • 300 DPI</span><br>
                                <span class="mx-4 text-white">Artist Approved Style Guide</span><br>
                                <span class="mx-4 text-white">5 Social Sizes: 1080x1080, 1080x1920, 1080x1350, 1200x628, 800x419 • Template Files • 300 DPI</span><br>
                                <span class="mx-4 text-white">6 Banner Sizes: 160x600, 300x250, 300x600, 320x50, 728x90, 970x250 • Template Files • 300 DPI</span><br>
                                <span class="mx-4 text-white">1 Print Size: 11x17 • Template File • 300 DPI</span>
                            </label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="row g-3">
                <div class="col-md-12 col-12">
                    <div class="ms-3">
                        <h5 class="mb-2 text-light">LOCALIZATION</h5>
                        <div class="form-check d-flex align-items-start">
                            <input class="form-check-input" type="checkbox" value="1" id="sm_single_market_localization_add_market" name="sm_single_market_localization_add_market" data-invoice-cost="50.00" data-invoice-multiplier="sm-market-multiplier">
                            <label class="form-check-label ms-3 text-white" for="sm_single_market_localization_add_market">
                                Add date, venue and ticketing localization. $50 per market. Additional changes after delivery will incur additional charges.
                            </label>
                        </div>
                    </div>
                    <div class="ms-3 mt-2">
                        <div class="form-check d-flex align-items-start">
                            <input class="form-check-input" type="checkbox" value="1" id="sm_single_market_localization_add_logo" name="sm_single_market_localization_add_logo" data-invoice-cost="50.00" data-invoice-multiplier="sm-market-multiplier">
                            <label class="form-check-label ms-3 text-white" for="sm_single_market_localization_add_logo">
                                Add venue or sponsor logo. $50 per market. Additional changes after delivery will incur additional charges. Upload logo(s) at bottom of order form. Logo inclusions dependent on artist management approval.
                            </label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="row g-3">
                <div class="col-md-12 col-12">
                    <div class="ms-3 mt-4">
                        <label class="form-label text-white">Additional Instructions</label><br>
                        <textarea name="sm_single_market_localization_additional_instructions" rows="3" cols="50" class="form-control"><?= htmlspecialchars($sm_localization_additional_instructions ?? '') ?></textarea>
                    </div>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-md-12 col-12">
                    <div class="ms-3"><hr>
                        <h5 class="mb-2 text-light">A LA CARTE / CUSTOM STATIC SIZES</h5>
                        <div class="alert alert-primary">
                            Custom sizes of approved designs can be ordered here including Billboards, Digital Billboards, Flyers, Posters and Web & Social sizes. Additional time and approval my be needed for custom sizes.
                        </div>
                    </div>
                    <div class="ms-3 mt-2">
                        <div class="form-check d-flex align-items-start">
                            <input class="form-check-input" type="checkbox" value="1" id="sm_single_market_custom_size_standard" name="sm_single_market_custom_size_standard" data-invoice-cost="50.00" data-invoice-multiplier="sm-market-multiplier">
                            <label class="form-check-label ms-3 text-white" for="sm_single_market_custom_size_standard">
                                Standard Custom Assets
                            </label>
                        </div>
                    </div>
                </div>
                <div id="single-market-custom-asset-container" style="display: none;">
                    <div class="col-md-12 col-12 single-market-custom-asset-block">
                        <div class="ms-3 mb-2">
                            <div class="mb-12">
                                <div class="row">
                                    <div class="col-md-2 text-center">
                                        <input type="text" name="sm_single_market_custom_size_standard[][width]" class="form-control" value="">
                                    </div>
                                    <div class="col-md-1 text-light text-center mt-2">
                                        X
                                    </div>
                                    <div class="col-md-2 text-center">
                                        <input type="text" name="sm_single_market_custom_size_standard[][height]" class="form-control" value="">
                                    </div>
                                    <div class="col-md-2">
                                        <select name="sm_single_market_custom_size_standard[][unit]" class="form-select">
                                            <option value="">Select Unit</option>
                                            <option value="Pixels" <?= ($sm_custom_size_standard_unit ?? '') === 'Pixels' ? 'selected' : '' ?>>Pixels</option>
                                            <option value="mm" <?= ($sm_custom_size_standard_unit ?? '') === 'mm' ? 'selected' : '' ?>>mm</option>
                                            <option value="cm" <?= ($sm_custom_size_standard_unit ?? '') === 'cm' ? 'selected' : '' ?>>cm</option>
                                            <option value="Inches" <?= ($sm_custom_size_standard_unit ?? '') === 'Inches' ? 'selected' : '' ?>>Inches</option>
                                            <option value="Feet" <?= ($sm_custom_size_standard_unit ?? '') === 'Feet' ? 'selected' : '' ?>>Feet</option>
                                        </select>
                                    </div>
                                    <div class="col-md-2">
                                        <!-- Placeholder for remove button (dynamically inserted) -->
                                    </div>
                                </div>

                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="ms-3 mt-2" style="display: none;">
                <button type="button" class="btn btn-outline-info btn-sm" id="sm-single-market-add-custom-asset-btn" data-invoice-cost="50.00" data-invoice-multiplier="sm-market-multiplier">Add Custom Asset</button>
            </div>

            <div class="row g-3 mt-1">
                <div class="col-md-12 col-12">
                    <div class="ms-3 mt-2">
                        <div class="form-check d-flex align-items-start">
                            <input class="form-check-input" type="checkbox" value="1" id="sm_single_market_custom_size_spec_sheet" name="sm_single_market_custom_size_spec_sheet" data-invoice-cost="100.00" data-invoice-multiplier="sm-market-multiplier">
                            <label class="form-check-label ms-3 text-white" for="sm_single_market_custom_size_spec_sheet">
                                Assets Utilizing Spec Sheet with Safety Areas
                            </label>
                        </div>
                    </div>
                </div>
                <div id="single-market-custom-size-spec-sheet-container" style="display: none;">
                    <div class="col-md-12 col-12 single-market-custom-size-spec-sheet-block">
                        <div class="ms-3 mb-2">
                            <div class="mb-12">
                                <div class="row">
                                    <div class="col-md-2 text-center">
                                        <input type="text" name="sm_single_market_custom_sizes_spec_sheet[][width]" class="form-control" value="">
                                    </div>
                                    <div class="col-md-1 text-light text-center mt-2">
                                        X
                                    </div>
                                    <div class="col-md-2 text-center">
                                        <input type="text" name="sm_single_market_custom_sizes_spec_sheet[][height]" class="form-control" value="">
                                    </div>
                                    <div class="col-md-2">
                                        <select name="sm_single_market_custom_size_spec_sheet[][unit]" class="form-select">
                                            <option value="">Select Unit</option>
                                            <option value="Pixels" <?= ($sm_single_market_custom_sizes_spec_sheet_unit ?? '') === 'Pixels' ? 'selected' : '' ?>>Pixels</option>
                                            <option value="mm" <?= ($sm_single_market_custom_sizes_spec_sheet_unit ?? '') === 'mm' ? 'selected' : '' ?>>mm</option>
                                            <option value="cm" <?= ($sm_single_market_custom_sizes_spec_sheet_unit ?? '') === 'cm' ? 'selected' : '' ?>>cm</option>
                                            <option value="Inches" <?= ($sm_single_market_custom_sizes_spec_sheet_unit ?? '') === 'Inches' ? 'selected' : '' ?>>Inches</option>
                                            <option value="Feet" <?= ($sm_single_market_custom_sizes_spec_sheet_unit ?? '') === 'Feet' ? 'selected' : '' ?>>Feet</option>
                                        </select>
                                    </div>
                                    <div class="col-md-2">
                                        <!-- Placeholder for remove button (dynamically inserted) -->
                                    </div>
                                </div>

                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="ms-3 mt-2" style="display: none;">
                <button type="button" class="btn btn-outline-info btn-sm" id="sm-single-market-custom-size-add-spec-sheet-btn" data-invoice-cost="100.00" data-invoice-multiplier="sm-market-multiplier">Add Custom Asset</button>
            </div>
            <div class="row g-3 mt-1">
                <div class="col-md-12">
                    <div class="mb-12">
                        <label class="form-label">Additional Instructions</label><br>
                        <textarea name="sm_single_market_custom_sizes_additional_instructions" rows="3" cols="50" class="form-control"><?= htmlspecialchars($sm_single_market_custom_sizes_additional_instructions ?? '') ?></textarea>
                    </div>
                </div>
            </div>
        </div>
    </div><!-- end single market -->



    <!-- Upload Spec Sheets and Logos -->
    <div class="card mb-4 bg-dark">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">5. Upload Spec Sheets and Logos</h5>
        </div>
        <div class="card-body bg-dark text-white">
            <p>Order Details fields...</p>
        </div>
    </div>

</div>

<!-- Fixed footer -->
<div id="invoice-total-footer" class="bg-dark text-secondary p-3 fixed-bottom fw-bold d-flex justify-content-between align-items-center border-top border-primary" style="border-top: 2px solid #30115E !important;">
    <div class="mx-auto">
        Estimated Invoice Cost: $<span id="invoice-total">0.00</span>
    </div>
</div>
