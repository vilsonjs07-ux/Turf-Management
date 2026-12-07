<?php
/**
 * Turf Setup: Venue Info, Hours, Sports, Amenities, Pitch Splits & Secure Photo Upload.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/admin_layout.php';

$user = requireRole([ROLE_SUPER_ADMIN, ROLE_OWNER]);
$activeTurf = resolveSelectedTurf($user);
$turfId = $activeTurf ? (int) $activeTurf['id'] : 1;

renderAdminHeader('Turf Setup', 'setup', $user, $activeTurf);
?>

<h1 style="margin-top:0;">Turf Setup &amp; Media</h1>
<div id="ts-alert" class="alert hidden"></div>

<section class="section-card">
    <h2>Venue Profile, Hours &amp; Amenities</h2>
    <form id="turf-form" style="display:grid; gap:0.85rem;">
        <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:0.75rem;">
            <div>
                <label class="form-label" for="t-name">Turf Name</label>
                <input id="t-name" type="text" class="form-input" required>
            </div>
            <div>
                <label class="form-label" for="t-open">Opening Time</label>
                <input id="t-open" type="time" class="form-input" required>
            </div>
            <div>
                <label class="form-label" for="t-close">Closing Time</label>
                <input id="t-close" type="time" class="form-input" required>
            </div>
        </div>
        <div>
            <label class="form-label" for="t-tagline">Tagline</label>
            <input id="t-tagline" type="text" class="form-input">
        </div>
        <div>
            <label class="form-label" for="t-desc">Description</label>
            <textarea id="t-desc" rows="3" class="form-input"></textarea>
        </div>
        <div>
            <label class="form-label" for="t-rules">Ground Rules</label>
            <textarea id="t-rules" rows="3" class="form-input"></textarea>
        </div>
        <div>
            <label class="form-label" for="t-ctext">Cancellation Policy Summary</label>
            <textarea id="t-ctext" rows="2" class="form-input"></textarea>
        </div>
        <div style="display:flex; flex-wrap:wrap; gap:1.25rem;">
            <label class="checkbox-row"><input id="t-flood" type="checkbox"><span>LED Floodlights Available</span></label>
            <label class="checkbox-row"><input id="t-adv" type="checkbox"><span>Allow Advance Deposit</span></label>
            <div style="max-width:160px;">
                <label class="form-label" for="t-advpct">Deposit %</label>
                <input id="t-advpct" type="number" min="10" max="90" class="form-input">
            </div>
        </div>
        <div>
            <span class="form-label">Sports Offered</span>
            <div id="sports-checks" class="tag-row" style="gap:1rem;"></div>
        </div>
        <div>
            <span class="form-label">Amenities</span>
            <div id="amenities-checks" class="tag-row" style="gap:1rem;"></div>
        </div>
        <div>
            <button type="submit" class="btn btn-primary">Save Venue Settings</button>
        </div>
    </form>
</section>

<section class="section-card">
    <h2>Pitch Splits &amp; Base Pricing</h2>
    <div id="pitches-wrap" class="pitch-list" style="margin-bottom:1.25rem;"></div>

    <h3>Add New Pitch</h3>
    <form id="pitch-form" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap:0.65rem; align-items:end;">
        <div>
            <label class="form-label" for="p-name">Pitch Name</label>
            <input id="p-name" type="text" class="form-input" placeholder="e.g. Pitch C (7v7)" required>
        </div>
        <div>
            <label class="form-label" for="p-type">Type</label>
            <select id="p-type" class="form-select">
                <option value="5v5">5v5</option>
                <option value="7v7">7v7</option>
                <option value="9v9">9v9</option>
                <option value="full">Full Arena</option>
                <option value="cricket_full">Cricket Full</option>
                <option value="cricket_net">Cricket Net</option>
            </select>
        </div>
        <div>
            <label class="form-label" for="p-parent">Parent Pitch (if split)</label>
            <select id="p-parent" class="form-select"><option value="">None (Independent)</option></select>
        </div>
        <div>
            <label class="form-label" for="p-size">Size Label</label>
            <input id="p-size" type="text" class="form-input" placeholder="60 x 40 ft">
        </div>
        <div>
            <label class="form-label" for="p-price">Base Price (Rs/hr)</label>
            <input id="p-price" type="number" min="100" step="10" class="form-input" required>
        </div>
        <button type="submit" class="btn btn-accent">Add Pitch</button>
    </form>
</section>

<section class="section-card">
    <h2>Turf Photo Gallery (Secure Upload)</h2>
    <div id="images-grid" class="turf-grid" style="margin-bottom:1rem;"></div>

    <form id="upload-form" style="display:flex; flex-wrap:wrap; gap:0.65rem; align-items:end;">
        <div style="flex:1 1 220px; min-width:0;">
            <label class="form-label" for="photo-file">Upload Photo (JPG / PNG / WebP, max 5MB)</label>
            <input id="photo-file" type="file" accept="image/jpeg,image/png,image/webp" class="form-input" required>
        </div>
        <div style="flex:1 1 200px; min-width:0;">
            <label class="form-label" for="photo-alt">Caption / Alt Text</label>
            <input id="photo-alt" type="text" class="form-input" placeholder="e.g. Evening match under floodlights">
        </div>
        <button type="submit" class="btn btn-primary">Upload &amp; Optimize</button>
    </form>
</section>

<?php renderAdminFooter(); ?>
<script>
(() => {
    const turfId = <?= (int) $turfId ?>;
    const alertEl = document.getElementById('ts-alert');

    function esc(s) {
        const d = document.createElement('div');
        d.textContent = s ?? '';
        return d.innerHTML;
    }

    function imgUrl(filePath) {
        return filePath.startsWith('uploads/') ? `../${filePath}` : `../public/${filePath}`;
    }

    async function loadSetup() {
        const data = await MahixApi.get(`../api/admin/turf-setup.php?turf_id=${turfId}`);
        const t = data.turf;
        document.getElementById('t-name').value = t.name || '';
        document.getElementById('t-open').value = (t.opening_time || '06:00').slice(0, 5);
        document.getElementById('t-close').value = (t.closing_time || '23:00').slice(0, 5);
        document.getElementById('t-tagline').value = t.tagline || '';
        document.getElementById('t-desc').value = t.description || '';
        document.getElementById('t-rules').value = t.rules || '';
        document.getElementById('t-ctext').value = t.cancellation_policy_text || '';
        document.getElementById('t-flood').checked = Boolean(t.has_floodlights);
        document.getElementById('t-adv').checked = Boolean(t.allow_advance_deposit);
        document.getElementById('t-advpct').value = t.advance_deposit_pct || 30;

        const selSports = new Set(data.selected_sports || []);
        document.getElementById('sports-checks').innerHTML = (data.all_sports || []).map((s) => `
            <label class="checkbox-row"><input type="checkbox" class="js-sport" value="${s.id}" ${selSports.has(Number(s.id)) ? 'checked' : ''}><span>${esc(s.name)}</span></label>
        `).join('');

        const selAmenities = new Set(data.selected_amenities || []);
        document.getElementById('amenities-checks').innerHTML = (data.all_amenities || []).map((a) => `
            <label class="checkbox-row"><input type="checkbox" class="js-amenity" value="${a.id}" ${selAmenities.has(Number(a.id)) ? 'checked' : ''}><span>${esc(a.name)}</span></label>
        `).join('');

        const pitches = data.pitches || [];
        document.getElementById('p-parent').innerHTML = '<option value="">None (Independent)</option>' +
            pitches.map((p) => `<option value="${p.id}">${esc(p.name)}</option>`).join('');

        document.getElementById('pitches-wrap').innerHTML = pitches.map((p) => `
            <div class="pitch-card">
                <div>
                    <strong>${esc(p.name)}</strong> <span class="pill pill-muted">${esc(p.pitch_type)}</span>
                    <div class="turf-card-loc">${esc(p.size_label || '')} · Rs ${p.base_price}/hr</div>
                </div>
                <span class="pill">${p.is_active ? 'Active' : 'Inactive'}</span>
            </div>
        `).join('');

        document.getElementById('images-grid').innerHTML = (data.images || []).map((img) => `
            <div class="turf-card">
                <div class="turf-card-media"><img src="${esc(imgUrl(img.file_path))}" alt="${esc(img.alt_text || '')}"></div>
                <div class="turf-card-body" style="flex-direction:row; justify-content:space-between; align-items:center;">
                    <span>${img.is_primary ? '<span class="pill">Primary</span>' : esc(img.alt_text || '')}</span>
                    <div class="tag-row">
                        ${!img.is_primary ? `<button type="button" class="btn btn-ghost btn-sm js-prim-img" data-id="${img.id}">Make Primary</button>` : ''}
                        <button type="button" class="btn btn-ghost btn-sm js-del-img" data-id="${img.id}">Delete</button>
                    </div>
                </div>
            </div>
        `).join('');

        document.querySelectorAll('.js-prim-img').forEach((b) => {
            b.addEventListener('click', async () => {
                await MahixApi.post('../api/admin/turf-setup.php', { turf_id: turfId, action: 'set_primary_image', image_id: Number(b.dataset.id) });
                loadSetup();
            });
        });
        document.querySelectorAll('.js-del-img').forEach((b) => {
            b.addEventListener('click', async () => {
                await MahixApi.post('../api/admin/turf-setup.php', { turf_id: turfId, action: 'delete_image', image_id: Number(b.dataset.id) });
                loadSetup();
            });
        });
    }

    document.getElementById('turf-form').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        try {
            await MahixApi.post('../api/admin/turf-setup.php', {
                turf_id: turfId,
                action: 'save_turf',
                name: document.getElementById('t-name').value.trim(),
                opening_time: document.getElementById('t-open').value + ':00',
                closing_time: document.getElementById('t-close').value + ':00',
                tagline: document.getElementById('t-tagline').value.trim(),
                description: document.getElementById('t-desc').value.trim(),
                rules: document.getElementById('t-rules').value.trim(),
                cancellation_policy_text: document.getElementById('t-ctext').value.trim(),
                has_floodlights: document.getElementById('t-flood').checked,
                allow_advance_deposit: document.getElementById('t-adv').checked,
                advance_deposit_pct: Number(document.getElementById('t-advpct').value || 30),
                sport_ids: Array.from(document.querySelectorAll('.js-sport:checked')).map((el) => Number(el.value)),
                amenity_ids: Array.from(document.querySelectorAll('.js-amenity:checked')).map((el) => Number(el.value)),
            });
            alertEl.textContent = 'Turf settings saved.';
            alertEl.className = 'alert alert-success';
        } catch (err) {
            alertEl.textContent = err.message;
            alertEl.className = 'alert alert-error';
        }
    });

    document.getElementById('pitch-form').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        try {
            await MahixApi.post('../api/admin/turf-setup.php', {
                turf_id: turfId,
                action: 'save_pitch',
                name: document.getElementById('p-name').value.trim(),
                pitch_type: document.getElementById('p-type').value,
                parent_pitch_id: document.getElementById('p-parent').value || null,
                size_label: document.getElementById('p-size').value.trim(),
                base_price: Number(document.getElementById('p-price').value),
            });
            document.getElementById('pitch-form').reset();
            loadSetup();
        } catch (err) {
            alertEl.textContent = err.message;
            alertEl.className = 'alert alert-error';
        }
    });

    document.getElementById('upload-form').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const fileInput = document.getElementById('photo-file');
        if (!fileInput.files[0]) return;
        const fd = new FormData();
        fd.append('turf_id', String(turfId));
        fd.append('action', 'upload_image');
        fd.append('alt_text', document.getElementById('photo-alt').value.trim());
        fd.append('photo', fileInput.files[0]);

        try {
            await MahixApi.post('../api/admin/turf-setup.php', fd);
            document.getElementById('upload-form').reset();
            alertEl.textContent = 'Photo uploaded & optimized.';
            alertEl.className = 'alert alert-success';
            loadSetup();
        } catch (err) {
            alertEl.textContent = err.message;
            alertEl.className = 'alert alert-error';
        }
    });

    loadSetup();
})();
</script>
