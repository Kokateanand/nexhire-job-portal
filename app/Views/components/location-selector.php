<?php
/**
 * Reusable Cascading India Location Selector Component
 * Purely HTML-based, database-driven rendering with instant fallback & custom input modes.
 *
 * Include in any view like:
 *   <?php
 *   $locationPrefix     = 'job';
 *   $showPincode        = true;
 *   $showTaluka         = true;
 *   $required           = true;
 *   $selectedStateId    = $job['state_id'] ?? null;
 *   $selectedDistrictId = $job['district_id'] ?? null;
 *   $selectedTalukaId   = $job['taluka_id'] ?? null;
 *   $selectedVillageText= $job['village_text'] ?? '';
 *   $selectedPincode    = $job['pincode'] ?? '';
 *   include VIEWS_PATH . '/components/location-selector.php';
 *   ?>
 */

// Defaults
$locationPrefix      = isset($locationPrefix) ? trim((string)$locationPrefix) : 'loc';
$locField = function(string $name) use ($locationPrefix): string {
    return ($locationPrefix !== '') ? ($locationPrefix . '_' . $name) : $name;
};

$showPincode         = $showPincode         ?? true;
$showTaluka          = $showTaluka          ?? true;
$required            = $required            ?? false;
$selectedCountryId   = $selectedCountryId   ?? 1; // Default: 1 (India)

// Form state preservation: check passed variable first, then Validator::old
$selectedStateId     = isset($selectedStateId) ? $selectedStateId : null;
$selectedDistrictId  = isset($selectedDistrictId) ? $selectedDistrictId : null;
$selectedTalukaId    = isset($selectedTalukaId) ? $selectedTalukaId : null;
$selectedVillageId   = isset($selectedVillageId) ? $selectedVillageId : null;
$selectedVillageText = isset($selectedVillageText) ? $selectedVillageText : '';
$selectedPincode     = isset($selectedPincode) ? $selectedPincode : '';

$selectedStateId     = (!empty($selectedStateId) || $selectedStateId === 'other') ? $selectedStateId : (class_exists('Validator') ? Validator::old($locField('state_id')) : null);
$selectedDistrictId  = (!empty($selectedDistrictId) || $selectedDistrictId === 'other') ? $selectedDistrictId : (class_exists('Validator') ? Validator::old($locField('district_id')) : null);
$selectedTalukaId    = (!empty($selectedTalukaId) || $selectedTalukaId === 'other') ? $selectedTalukaId : (class_exists('Validator') ? Validator::old($locField('taluka_id')) : null);
$selectedVillageId   = (!empty($selectedVillageId) || $selectedVillageId === 'other') ? $selectedVillageId : (class_exists('Validator') ? Validator::old($locField('village_id')) : null);
$selectedVillageText = (!empty($selectedVillageText)) ? $selectedVillageText : (class_exists('Validator') ? Validator::old($locField('village_text'), '') : '');
$selectedPincode     = (!empty($selectedPincode)) ? $selectedPincode : (class_exists('Validator') ? Validator::old($locField('pincode'), '') : '');
$reqAttr             = $required ? 'required' : '';

// Custom inputs preservation
$selectedStateCustom    = isset($selectedStateCustom) ? $selectedStateCustom : (class_exists('Validator') ? Validator::old($locField('state_custom'), '') : '');
$selectedDistrictCustom = isset($selectedDistrictCustom) ? $selectedDistrictCustom : (class_exists('Validator') ? Validator::old($locField('district_custom'), '') : '');
$selectedTalukaCustom   = isset($selectedTalukaCustom) ? $selectedTalukaCustom : (class_exists('Validator') ? Validator::old($locField('taluka_custom'), '') : '');
$selectedVillageCustom  = isset($selectedVillageCustom) ? $selectedVillageCustom : (class_exists('Validator') ? Validator::old($locField('village_custom'), $selectedVillageText) : $selectedVillageText);

// Server-side preload for 100% reliable instantaneous rendering
require_once dirname(__DIR__, 2) . '/Core/LocationService.php';
$allStates          = LocationService::getStates();
$preloadedDistricts = ($selectedStateId && is_numeric($selectedStateId) && (int)$selectedStateId > 0) ? LocationService::getDistricts((int)$selectedStateId) : [];
$preloadedTalukas   = ($selectedDistrictId && is_numeric($selectedDistrictId) && (int)$selectedDistrictId > 0) ? LocationService::getTalukas((int)$selectedDistrictId) : [];
$preloadedVillages  = ($selectedTalukaId && is_numeric($selectedTalukaId) && (int)$selectedTalukaId > 0) ? LocationService::getVillages((int)$selectedTalukaId) : [];

// Determine initial "Other" / manual mode states
$hasNoDbDistricts = ($selectedStateId && is_numeric($selectedStateId) && (int)$selectedStateId > 0 && empty($preloadedDistricts));
$isStateOther     = ($selectedStateId === 'other' || (!empty($selectedStateCustom) && empty($selectedStateId)));
$isDistrictOther  = $isStateOther || ($selectedDistrictId === 'other') || $hasNoDbDistricts || (!empty($selectedDistrictCustom) && empty($selectedDistrictId));
if ($isDistrictOther && empty($selectedDistrictId)) {
    $selectedDistrictId = 'other';
}

$hasNoDbTalukas = ($selectedDistrictId && is_numeric($selectedDistrictId) && (int)$selectedDistrictId > 0 && empty($preloadedTalukas));
$isTalukaOther   = $isDistrictOther || ($selectedTalukaId === 'other') || $hasNoDbTalukas || (!empty($selectedTalukaCustom) && empty($selectedTalukaId));
if ($isTalukaOther && empty($selectedTalukaId)) {
    $selectedTalukaId = 'other';
}

// If a taluka has 0 villages registered in DB or village is "other" or custom text is provided:
$hasNoDbVillages = ($selectedTalukaId && is_numeric($selectedTalukaId) && (int)$selectedTalukaId > 0 && empty($preloadedVillages));
$isVillageOther  = $isTalukaOther || ($selectedVillageId === 'other') || $hasNoDbVillages || (!empty($selectedVillageCustom) && empty($selectedVillageId));
if ($isVillageOther && empty($selectedVillageId)) {
    $selectedVillageId = 'other';
}

$canDistrictBack = (!$isStateOther && $selectedDistrictId === 'other' && !$hasNoDbDistricts);
$canTalukaBack   = (!$isDistrictOther && $selectedTalukaId === 'other' && !$hasNoDbTalukas);
$canVillageBack  = (!$isTalukaOther && ($selectedVillageId === 'other' || $hasNoDbVillages) && !empty($preloadedVillages));
?>
<div class="location-selector" data-prefix="<?= htmlspecialchars($locationPrefix) ?>">

    <!-- Country (India default) -->
    <div class="form-group" style="display:none;">
        <label class="form-label" for="<?= e($locField('country_id')) ?>">Country</label>
        <select name="<?= e($locField('country_id')) ?>"
                id="<?= e($locField('country_id')) ?>"
                class="form-control"
                data-role="country"
                data-selected="<?= htmlspecialchars((string)$selectedCountryId) ?>">
            <option value="1">India</option>
        </select>
    </div>

    <!-- 1. State -->
    <div class="form-group loc-group" data-field="state">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-6">
            <label class="form-label nh-mb-0" for="<?= e($locField('state_id')) ?>">State <?= $required ? '<span style="color:#e74c3c">*</span>' : '' ?></label>
            <button type="button" class="btn-loc-back" data-action="back-to-state-select" style="<?= $isStateOther ? 'display:inline-flex;' : 'display:none;' ?> align-items:center; gap:5px; background:none; border:none; color:var(--primary); font-size:12px; font-weight:600; cursor:pointer; padding:0; text-decoration:none;">
                <i class="fas fa-undo-alt"></i> Choose from list
            </button>
        </div>
        <div class="input-icon loc-select-wrap" id="<?= e($locField('state_select_wrap')) ?>" style="<?= $isStateOther ? 'display:none;' : 'display:block;' ?> position:relative;">
            <i class="fas fa-map-marked-alt loc-left-icon" style="position:absolute;left:16px;top:50%;transform:translateY(-50%);color:var(--text-muted);z-index:1;pointer-events:none;"></i>
            <select name="<?= e($locField('state_id')) ?>"
                    id="<?= e($locField('state_id')) ?>"
                    class="form-control loc-select <?= Validator::hasError($locField('state_id')) ? 'is-invalid' : '' ?>"
                    data-role="state"
                    data-selected="<?= htmlspecialchars((string)$selectedStateId) ?>"
                    <?= e($reqAttr) ?>>
                <option value="">Select State</option>
                <?php foreach ($allStates as $s): ?>
                <option value="<?= (int)$s['id'] ?>" <?= ((string)$s['id'] === (string)$selectedStateId) ? 'selected' : '' ?>><?= htmlspecialchars($s['name']) ?></option>
                <?php endforeach; ?>
                <option value="other" class="loc-opt-other" <?= $isStateOther ? 'selected' : '' ?>>➕ Other (Enter State Manually)</option>
            </select>
        </div>

        <!-- Manual State Entry (Opens if State is "Other") -->
        <div class="loc-manual-wrap manual-state-wrapper" id="<?= e($locField('state_manual_wrap')) ?>" style="<?= $isStateOther ? 'display:block;' : 'display:none;' ?> margin-top:2px; position:relative;">
            <label class="sr-only" for="<?= e($locField('state_custom')) ?>">Enter state name manually</label>
            <div class="input-icon nh-pos-rel">
                <i class="fas fa-edit loc-left-icon" style="position:absolute;left:16px;top:50%;transform:translateY(-50%);color:var(--text-muted);z-index:1;pointer-events:none;"></i>
                <input type="text"
                       name="<?= e($locField('state_custom')) ?>"
                       id="<?= e($locField('state_custom')) ?>"
                       class="form-control"
                       style="padding-left:44px; padding-right:16px;"
                       placeholder="Enter state name"
                       value="<?= htmlspecialchars($selectedStateCustom) ?>"
                       data-role="state-custom">
            </div>
        </div>

        <?php if (Validator::hasError($locField('state_id'))): ?>
        <div class="form-error" style="color:#e74c3c; font-size:0.8rem; margin-top:4px; font-weight:500;"><i class="fas fa-exclamation-circle"></i> <?= e(Validator::getError($locField('state_id'))) ?></div>
        <?php endif; ?>
    </div>

    <!-- 2. District -->
    <div class="form-group loc-group" data-field="district">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-6">
            <label class="form-label nh-mb-0" for="<?= e($locField('district_id')) ?>">District <?= $required ? '<span style="color:#e74c3c">*</span>' : '' ?></label>
            <button type="button" class="btn-loc-back" data-action="back-to-district-select" style="<?= $canDistrictBack ? 'display:inline-flex;' : 'display:none;' ?> align-items:center; gap:5px; background:none; border:none; color:var(--primary); font-size:12px; font-weight:600; cursor:pointer; padding:0; text-decoration:none;">
                <i class="fas fa-undo-alt"></i> Choose from list
            </button>
        </div>
        <div class="input-icon loc-select-wrap" id="<?= e($locField('district_select_wrap')) ?>" style="<?= $isDistrictOther ? 'display:none;' : 'display:block;' ?> position:relative;">
            <i class="fas fa-city loc-left-icon" style="position:absolute;left:16px;top:50%;transform:translateY(-50%);color:var(--text-muted);z-index:1;pointer-events:none;"></i>
            <select name="<?= e($locField('district_id')) ?>"
                    id="<?= e($locField('district_id')) ?>"
                    class="form-control loc-select <?= Validator::hasError($locField('district_id')) ? 'is-invalid' : '' ?>"
                    data-role="district"
                    data-selected="<?= htmlspecialchars((string)$selectedDistrictId) ?>"
                    <?= (empty($preloadedDistricts) && !$selectedDistrictId) ? 'disabled' : '' ?>
                    <?= e($reqAttr) ?>>
                <option value="">Select District</option>
                <?php foreach ($preloadedDistricts as $d): ?>
                <option value="<?= (int)$d['id'] ?>" <?= ((string)$d['id'] === (string)$selectedDistrictId) ? 'selected' : '' ?>><?= htmlspecialchars($d['name']) ?></option>
                <?php endforeach; ?>
                <option value="other" class="loc-opt-other" <?= ($selectedDistrictId === 'other') ? 'selected' : '' ?>>➕ Other (Enter District Manually)</option>
            </select>
        </div>

        <!-- Manual District Entry (Opens if District is "Other" or State is "Other") -->
        <div class="loc-manual-wrap manual-district-wrapper" id="<?= e($locField('district_manual_wrap')) ?>" style="<?= $isDistrictOther ? 'display:block;' : 'display:none;' ?> margin-top:2px; position:relative;">
            <label class="sr-only" for="<?= e($locField('district_custom')) ?>">Enter district name manually</label>
            <div class="input-icon nh-pos-rel">
                <i class="fas fa-edit loc-left-icon" style="position:absolute;left:16px;top:50%;transform:translateY(-50%);color:var(--text-muted);z-index:1;pointer-events:none;"></i>
                <input type="text"
                       name="<?= e($locField('district_custom')) ?>"
                       id="<?= e($locField('district_custom')) ?>"
                       class="form-control"
                       style="padding-left:44px; padding-right:16px;"
                       placeholder="Enter district name"
                       value="<?= htmlspecialchars($selectedDistrictCustom) ?>"
                       data-role="district-custom">
            </div>
            <?php if ($hasNoDbDistricts): ?>
            <div style="font-size:11px; color:#92400e; margin-top:4px; font-weight:500;">
                <i class="fas fa-info-circle"></i> No registered districts in master database for this state. Please enter manually.
            </div>
            <?php endif; ?>
        </div>

        <?php if (Validator::hasError($locField('district_id'))): ?>
        <div class="form-error" style="color:#e74c3c; font-size:0.8rem; margin-top:4px; font-weight:500;"><i class="fas fa-exclamation-circle"></i> <?= e(Validator::getError($locField('district_id'))) ?></div>
        <?php endif; ?>
    </div>

    <?php if ($showTaluka): ?>
    <!-- 3. Taluka / Tehsil -->
    <div class="form-group loc-group" data-field="taluka">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-6">
            <label class="form-label nh-mb-0" for="<?= e($locField('taluka_id')) ?>">Taluka / Tehsil <?= $required ? '<span style="color:#e74c3c">*</span>' : '' ?></label>
            <button type="button" class="btn-loc-back" data-action="back-to-taluka-select" style="<?= $canTalukaBack ? 'display:inline-flex;' : 'display:none;' ?> align-items:center; gap:5px; background:none; border:none; color:var(--primary); font-size:12px; font-weight:600; cursor:pointer; padding:0; text-decoration:none;">
                <i class="fas fa-undo-alt"></i> Choose from list
            </button>
        </div>
        <div class="input-icon loc-select-wrap" id="<?= e($locField('taluka_select_wrap')) ?>" style="<?= $isTalukaOther ? 'display:none;' : 'display:block;' ?> position:relative;">
            <i class="fas fa-map loc-left-icon" style="position:absolute;left:16px;top:50%;transform:translateY(-50%);color:var(--text-muted);z-index:1;pointer-events:none;"></i>
            <select name="<?= e($locField('taluka_id')) ?>"
                    id="<?= e($locField('taluka_id')) ?>"
                    class="form-control loc-select <?= Validator::hasError($locField('taluka_id')) ? 'is-invalid' : '' ?>"
                    data-role="taluka"
                    data-selected="<?= htmlspecialchars((string)$selectedTalukaId) ?>"
                    <?= (empty($preloadedTalukas) && !$selectedTalukaId) ? 'disabled' : '' ?>
                    <?= e($reqAttr) ?>>
                <option value="">Select Taluka</option>
                <?php foreach ($preloadedTalukas as $t): ?>
                <option value="<?= (int)$t['id'] ?>" <?= ((string)$t['id'] === (string)$selectedTalukaId) ? 'selected' : '' ?>><?= htmlspecialchars($t['name']) ?></option>
                <?php endforeach; ?>
                <option value="other" class="loc-opt-other" <?= ($selectedTalukaId === 'other') ? 'selected' : '' ?>>➕ Other (Enter Taluka Manually)</option>
            </select>
        </div>

        <!-- Manual Taluka Entry (Opens if Taluka is "Other" or parent is "Other") -->
        <div class="loc-manual-wrap manual-taluka-wrapper" id="<?= e($locField('taluka_manual_wrap')) ?>" style="<?= $isTalukaOther ? 'display:block;' : 'display:none;' ?> margin-top:2px; position:relative;">
            <label class="sr-only" for="<?= e($locField('taluka_custom')) ?>">Enter taluka / tehsil name manually</label>
            <div class="input-icon nh-pos-rel">
                <i class="fas fa-edit loc-left-icon" style="position:absolute;left:16px;top:50%;transform:translateY(-50%);color:var(--text-muted);z-index:1;pointer-events:none;"></i>
                <input type="text"
                       name="<?= e($locField('taluka_custom')) ?>"
                       id="<?= e($locField('taluka_custom')) ?>"
                       class="form-control"
                       style="padding-left:44px; padding-right:16px;"
                       placeholder="Enter taluka / tehsil name"
                       value="<?= htmlspecialchars($selectedTalukaCustom) ?>"
                       data-role="taluka-custom">
            </div>
            <?php if ($hasNoDbTalukas): ?>
            <div style="font-size:11px; color:#92400e; margin-top:4px; font-weight:500;">
                <i class="fas fa-info-circle"></i> No registered talukas in master database for this district. Please enter manually.
            </div>
            <?php endif; ?>
        </div>

        <?php if (Validator::hasError($locField('taluka_id'))): ?>
        <div class="form-error" style="color:#e74c3c; font-size:0.8rem; margin-top:4px; font-weight:500;"><i class="fas fa-exclamation-circle"></i> <?= e(Validator::getError($locField('taluka_id'))) ?></div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- 4. Village / Town -->
    <div class="form-group loc-group" data-field="village">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-6">
            <label class="form-label nh-mb-0" for="<?= e($locField('village_id')) ?>">Village / Town <?= $required ? '<span style="color:#e74c3c">*</span>' : '' ?></label>
            <button type="button" class="btn-loc-back" data-action="back-to-village-select" style="<?= $canVillageBack ? 'display:inline-flex;' : 'display:none;' ?> align-items:center; gap:5px; background:none; border:none; color:var(--primary); font-size:12px; font-weight:600; cursor:pointer; padding:0; text-decoration:none;">
                <i class="fas fa-undo-alt"></i> Choose from list
            </button>
        </div>
        <div class="input-icon loc-select-wrap" id="<?= e($locField('village_select_wrap')) ?>" style="<?= $isVillageOther ? 'display:none;' : 'display:block;' ?> position:relative;">
            <i class="fas fa-home loc-left-icon" style="position:absolute;left:16px;top:50%;transform:translateY(-50%);color:var(--text-muted);z-index:1;pointer-events:none;"></i>
            <select name="<?= e($locField('village_id')) ?>"
                    id="<?= e($locField('village_id')) ?>"
                    class="form-control loc-select <?= (Validator::hasError($locField('village_id')) || Validator::hasError($locField('village_text')) || Validator::hasError($locField('village_custom'))) ? 'is-invalid' : '' ?>"
                    data-role="village"
                    data-selected="<?= htmlspecialchars((string)$selectedVillageId) ?>"
                    <?= (empty($preloadedVillages) && !$selectedVillageId) ? 'disabled' : '' ?>
                    <?= e($reqAttr) ?>>
                <option value="">Select Village / Town</option>
                <?php foreach ($preloadedVillages as $v): ?>
                <option value="<?= (int)$v['id'] ?>" data-pincode="<?= htmlspecialchars($v['pincode'] ?? '') ?>" <?= ((string)$v['id'] === (string)$selectedVillageId) ? 'selected' : '' ?>><?= htmlspecialchars($v['name']) ?></option>
                <?php endforeach; ?>
                <option value="other" class="loc-opt-other" <?= ($selectedVillageId === 'other' || $hasNoDbVillages) ? 'selected' : '' ?>>➕ Other (Enter Village Manually)</option>
            </select>
        </div>

        <!-- Manual Village Entry (Opens if Village is "Other" or parent is "Other" or no villages in DB) -->
        <div class="loc-manual-wrap manual-village-wrapper" id="<?= e($locField('village_manual_wrap')) ?>" style="<?= $isVillageOther ? 'display:block;' : 'display:none;' ?> margin-top:2px; position:relative;">
            <label class="sr-only" for="<?= e($locField('village_custom')) ?>">Enter village / town name manually</label>
            <div class="input-icon nh-pos-rel">
                <i class="fas fa-edit loc-left-icon" style="position:absolute;left:16px;top:50%;transform:translateY(-50%);color:var(--text-muted);z-index:1;pointer-events:none;"></i>
                <input type="text"
                       name="<?= e($locField('village_custom')) ?>"
                       id="<?= e($locField('village_custom')) ?>"
                       class="form-control"
                       style="padding-left:44px; padding-right:16px;"
                       placeholder="Enter village / town name"
                       value="<?= htmlspecialchars($selectedVillageCustom) ?>"
                       data-role="village-custom">
            </div>
            <?php if ($hasNoDbVillages): ?>
            <div style="font-size:11px; color:#92400e; margin-top:4px; font-weight:500;">
                <i class="fas fa-info-circle"></i> No registered villages in master database for this taluka. Please enter manually.
            </div>
            <?php endif; ?>
        </div>

        <!-- Hidden input for backwards compatibility -->
        <input type="hidden"
               name="<?= e($locField('village_text')) ?>"
               id="<?= e($locField('village_text')) ?>"
               value="<?= htmlspecialchars($selectedVillageText ?: $selectedVillageCustom) ?>"
               data-initial="<?= htmlspecialchars($selectedVillageText ?: $selectedVillageCustom) ?>"
               data-role="village-text">

        <?php if (Validator::hasError($locField('village_id'))): ?>
        <div class="form-error" style="color:#e74c3c; font-size:0.8rem; margin-top:4px; font-weight:500;"><i class="fas fa-exclamation-circle"></i> <?= e(Validator::getError($locField('village_id'))) ?></div>
        <?php elseif (Validator::hasError($locField('village_custom'))): ?>
        <div class="form-error" style="color:#e74c3c; font-size:0.8rem; margin-top:4px; font-weight:500;"><i class="fas fa-exclamation-circle"></i> <?= e(Validator::getError($locField('village_custom'))) ?></div>
        <?php elseif (Validator::hasError($locField('village_text'))): ?>
        <div class="form-error" style="color:#e74c3c; font-size:0.8rem; margin-top:4px; font-weight:500;"><i class="fas fa-exclamation-circle"></i> <?= e(Validator::getError($locField('village_text'))) ?></div>
        <?php endif; ?>
    </div>

    <?php if ($showPincode): ?>
    <!-- 5. Pin Code -->
    <div class="form-group loc-group" data-field="pincode">
        <label class="form-label" for="<?= e($locField('pincode')) ?>">Pin Code <?= $required ? '<span style="color:#e74c3c">*</span>' : '' ?></label>
        <div class="input-icon nh-pos-rel">
            <i class="fas fa-map-pin loc-left-icon" style="position:absolute;left:16px;top:50%;transform:translateY(-50%);color:var(--text-muted);z-index:1;pointer-events:none;"></i>
            <input type="text"
                   name="<?= e($locField('pincode')) ?>"
                   id="<?= e($locField('pincode')) ?>"
                   class="form-control <?= Validator::hasError($locField('pincode')) ? 'is-invalid' : '' ?>"
                   style="padding-left:44px;"
                   placeholder="Enter 6-digit pincode"
                   maxlength="6"
                   inputmode="numeric"
                   value="<?= htmlspecialchars($selectedPincode) ?>"
                   data-role="pincode"
                   autocomplete="postal-code"
                   <?= e($reqAttr) ?>>
        </div>
        <div class="pincode-info" data-role="pincode-info"></div>
        <?php if (Validator::hasError($locField('pincode'))): ?>
        <div class="form-error" style="color:#e74c3c; font-size:0.8rem; margin-top:4px; font-weight:500;"><i class="fas fa-exclamation-circle"></i> <?= e(Validator::getError($locField('pincode'))) ?></div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

</div><!-- .location-selector -->
