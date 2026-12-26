import QRCode from 'qrcode';

Promise.all([...document.querySelectorAll('[data-assessment-qr]')].map(async image => {
    try {
        image.src = await QRCode.toDataURL(image.dataset.assessmentQr, {
            errorCorrectionLevel: 'M', margin: 4, width: 320,
        });
        await image.decode();
        image.hidden = false;
        image.nextElementSibling.textContent = 'QR Akses Penilaian';
    } catch {
        image.nextElementSibling.textContent = 'QR tidak tersedia. Gunakan tautan penilaian.';
    }
})).finally(() => {
    document.querySelector('[data-print-invitation]').disabled = false;
});
