<style>
    .pkpa-kop { display: grid; grid-template-columns: 82px minmax(0, 1fr); gap: 14px; align-items: center; padding: 0 0 9px; border-bottom: 3px solid #111; color: #111; }
    .pkpa-kop img { display: block; width: 82px; height: auto; }
    .pkpa-kop-name { font-size: 15pt; font-weight: bold; line-height: 1.12; }
    .pkpa-kop-faculty { margin-top: 2px; font-size: 13pt; font-weight: bold; }
    .pkpa-kop-accreditation { margin: 0 0 2px; font-size: 10pt; font-weight: bold; }
    .pkpa-kop-copy { text-align: center; font-size: 9pt; line-height: 1.22; overflow-wrap: anywhere; }
    @media screen and (max-width: 520px) {
        .pkpa-kop { grid-template-columns: 52px minmax(0, 1fr); gap: 8px; }
        .pkpa-kop img { width: 52px; }
        .pkpa-kop-name { font-size: 12pt; }
        .pkpa-kop-faculty { font-size: 10.5pt; }
    }
</style>
<div class="pkpa-kop" aria-label="Kop Fakultas Farmasi UBP Karawang">
    <img src="{{ asset('images/logo-ubp-karawang.png') }}" alt="Logo UBP Karawang" width="82" height="75">
    <div class="pkpa-kop-copy">
        <div class="pkpa-kop-name">UNIVERSITAS BUANA PERJUANGAN KARAWANG</div>
        <div class="pkpa-kop-faculty">FAKULTAS FARMASI</div>
        <div class="pkpa-kop-accreditation">TERAKREDITASI LAM-PTKes</div>
        <div>Jl. H.S Ronggowaluyo Telukjambe Timur Karawang 41361. Tel./Fax. (0267) 8403140</div>
        <div>Situs: ubpkarawang.ac.id &nbsp; Email: info@ubpkarawang.ac.id</div>
    </div>
</div>
