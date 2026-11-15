<div class="row justify-content-center">
    <div class="col-md-6 col-lg-5">
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                <span>Live Camera Scanner</span>
                <span class="badge bg-primary">QR &amp; Code 128</span>
            </div>
            <div class="card-body text-center">
                <div id="reader" style="width: 100%; min-height: 280px; border-radius: 8px; overflow: hidden; background: #000;"></div>
                <div id="scanFeedback" class="alert alert-info mt-3 d-none">
                    Scanning active. Hold label in front of camera...
                </div>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold">Manual Tag / Serial Lookup</div>
            <div class="card-body">
                <form onsubmit="handleManualLookup(event)" class="d-flex gap-2">
                    <input class="form-control font-monospace text-uppercase" id="manualTagInput" placeholder="e.g. NSG-DHK-100001" required>
                    <button class="btn btn-primary">Find</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="https://unpkg.com/html5-qrcode"></script>
<script>
    function onScanSuccess(decodedText) {
        let cleaned = decodedText.trim();
        try {
            let parsed = new URL(cleaned);
            let id = parsed.searchParams.get('id');
            if (id && parsed.searchParams.get('page') === 'asset') {
                window.location.href = '?page=asset&id=' + id;
                return;
            }
        } catch (e) {}

        fetch('?page=api-lookup-tag&tag=' + encodeURIComponent(cleaned))
            .then(r => r.json())
            .then(res => {
                if (res.found && res.url) {
                    window.location.href = res.url;
                } else {
                    alert('Tag or serial not recognized: ' + cleaned);
                }
            });
    }

    function handleManualLookup(e) {
        e.preventDefault();
        let val = document.getElementById('manualTagInput').value.trim();
        if (val) onScanSuccess(val);
    }

    let html5QrcodeScanner = new Html5QrcodeScanner(
        "reader", {
            fps: 10,
            qrbox: {
                width: 250,
                height: 180
            },
            aspectRatio: 1.0
        },
        false
    );
    html5QrcodeScanner.render(onScanSuccess);
</script>