@extends('layouts.app')

@section('title','Bangladesh Ansar & VDP Member List')

@section('content')
  <h2 class="h2 mb-4">Bangladesh Ansar & VDP Member List</h2>

  <div class="row g-3 mb-3">
    <div class="col-md-3">
      <label class="form-label">জেলা</label>
      <select id="district_id" class="form-select">
        <option value="">-- সব জেলা --</option>
        @foreach($districts as $d)
          <option value="{{ $d->id }}">{{ $d->name_bn ?? $d->name }}</option>
        @endforeach
      </select>
    </div>

    <div class="col-md-3">
      <label class="form-label">উপজেলা</label>
      <select id="upazila_id" class="form-select" disabled>
        <option value="">-- সব উপজেলা --</option>
      </select>
    </div>

    <div class="col-md-3">
      <label class="form-label">সার্চ</label>
      <input id="global_search" type="text" class="form-control" placeholder="Name/Name Bangla/NID/মোবাইল/ID…">
    </div>

    <div class="col-md-3 d-flex align-items-end gap-2">
      <button id="export_btn" type="button" class="btn btn-primary w-100" disabled>
        <span class="me-1">Excel Export</span>
        <span id="expSpin" class="spinner-border spinner-border-sm d-none"></span>
      </button>
    </div>
  </div>

  <div id="exportAlert" class="alert d-none" role="alert"></div>

  <div class="table-responsive">
    <table id="membersTable" class="table table-bordered table-striped w-100">
      <thead>
        <tr>
          <th>ID</th>
          <th>NID</th>
          <th>Name</th>
          <th>Name Bangla</th>
          <th>Mobile</th>
          <th>Father</th>
          <th>Mother</th>
          <th>Upazila</th>
          <th>District</th>
        </tr>
      </thead>
      <tbody></tbody>
    </table>
  </div>
@endsection

@push('scripts')
<script>
(function(){
  'use strict';

  const csrf       = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
  const $district  = $('#district_id');
  const $upazila   = $('#upazila_id');
  const $search    = $('#global_search');
  const $exportBtn = $('#export_btn');
  const $expSpin   = $('#expSpin');
  const $dlLink    = $('#downloadLink'); // if present in layout
  const $alertBox  = $('#exportAlert');

  let pollTimer = null;
  let currentFile = null;
  let currentXHR  = null;      // to abort DataTables requests
  const upazilaCache = new Map(); // simple in-memory cache

  function setAlert(type, msg){
    $alertBox.removeClass('d-none alert-success alert-danger alert-warning')
             .addClass('alert-'+type).text(msg);
  }
  function clearAlert(){ $alertBox.addClass('d-none').text(''); }

  // ---------- Upazila loader (with cache + minimal DOM writes) ----------
  async function loadUpazilas(districtId){
    const baseOption = '<option value="">-- সব উপজেলা --</option>';

    if(!districtId){
      $upazila.prop('disabled', true).html(baseOption);
      return;
    }

    if (upazilaCache.has(districtId)) {
      const items = upazilaCache.get(districtId);
      const html = baseOption + items.map(u => `<option value="${u.id}">${u.name_bn ?? u.name}</option>`).join('');
      $upazila.html(html).prop('disabled', false);
      return;
    }

    $upazila.prop('disabled', true).html('<option value="">লোড হচ্ছে...</option>');

    try{
      const url = '{{ route('members.upazilas') }}' + '?' + new URLSearchParams({ district_id: districtId });
      const res = await fetch(url, { headers: { 'Accept':'application/json' }});
      if(!res.ok) throw new Error('HTTP '+res.status);
      const data = await res.json();
      const items = Array.isArray(data) ? data : [];
      upazilaCache.set(districtId, items);

      const html = baseOption + items.map(u => `<option value="${u.id}">${u.name_bn ?? u.name}</option>`).join('');
      $upazila.html(html).prop('disabled', false);
    }catch(_e){
      $upazila.html('<option value="">লোড করা যাচ্ছে না</option>').prop('disabled', true);
    }
  }

  // ---------- DataTable (abortable, lean search) ----------
  $.fn.dataTable.ext.errMode = 'none'; // silence default alerts, keep same visible output

  const dt = $('#membersTable').DataTable({
    processing: true,
    serverSide: true,
    deferRender: true,
    pageLength: 10,                                 // keep same output
    lengthMenu: [[10,25,50,100],[10,25,50,100]],    // keep same output
    searchDelay: 400,                                // keep same output
    dom: 'lrtip', // l = length, r = processing, t = table, i = info, p = paginate (no 'f')
    ajax: function(data, callback){
      // attach filters
      data.district_id = $district.val() || '';
      data.upazila_id  = $upazila.val()  || '';
      // use DataTables' own search term (we set it via dt.search)
      data.search = data.search || {};
      data.search.value = $search.val() || '';


      // abort previous request (reduces server load + quicker UI)
      if (currentXHR && currentXHR.readyState !== 4) { try { currentXHR.abort(); } catch(e) {} }

      currentXHR = $.ajax({
        url: '{{ route('members.data') }}',
        type: 'GET',
        data: data,
        dataType: 'json',
        success: function(json){ callback(json); },
        error:   function(){ callback({ draw:data.draw, recordsTotal:0, recordsFiltered:0, data:[] }); },
        complete:function(){ currentXHR = null; }
      });
    },
    columns: [
      { data: 'member_id',    name: 'member_id' },
      { data: 'nid_no',       name: 'nid_no' },
      { data: 'name',         name: 'name' },
      { data: 'name_bn',      name: 'name_bn' },
      { data: 'mobile_no',    name: 'mobile_no' },
      { data: 'fathers_name', name: 'fathers_name' },
      { data: 'mothers_name', name: 'mothers_name' },
      { data: 'upazila_name', name: 'upazila_name' },
      { data: 'district_name',name: 'district_name' },
    ],
    language: {
      processing: "লোড হচ্ছে...",
      zeroRecords: "কোনো ডেটা নেই",
      infoEmpty: "০ থেকে ০ — মোট ০ টি",
      search: "Search:",
    },
    infoCallback: function(settings, start, end, max, total){
      const json = this.api().ajax.json();
      const t = json ? json.recordsFiltered : total;
      return `দেখানো হচ্ছে ${start} থেকে ${end} — মোট ${t} টি`;
    }
  });

  // ---------- Filters ----------
  $district.on('change', async function(){
    const d = $(this).val();
    $exportBtn.prop('disabled', !d);  // same behavior
    await loadUpazilas(d);
    dt.ajax.reload(null, true);       // reset to page 1
  });

  $upazila.on('change', function(){
    dt.ajax.reload(null, true);
  });

  // Smooth, low-overhead search: rAF debounce + DataTables native search
  (function(){
    let raf = 0, last = $search.val();
    $search.on('input', function(){
      const v = this.value;
      if (v === last) return;
      last = v;
      if (raf) cancelAnimationFrame(raf);
      raf = requestAnimationFrame(function(){
        dt.search(v).draw(); // lets DT handle its own search param
      });
    });
  })();

  // ---------- Export: queue -> poll -> auto-download ----------
  async function queueExport(){
    clearAlert();
    if($dlLink && $dlLink.length){ $dlLink.addClass('d-none'); }
    $exportBtn.prop('disabled', true);
    $expSpin.removeClass('d-none');

    try{
      const res = await fetch('{{ route('exports.queue') }}', {
        method: 'POST',
        headers: {
          'Content-Type':'application/json',
          'Accept':'application/json',
          'X-CSRF-TOKEN': csrf
        },
        body: JSON.stringify({
          district_id: parseInt($district.val(), 10),
          upazila_id: $upazila.val() ? parseInt($upazila.val(), 10) : null
    })
      });
      if(!res.ok) throw new Error('Queue failed');
      const json = await res.json();
      if(json.status !== 'queued' || !json.file) throw new Error('Bad response');
      currentFile = json.file;
      startPolling();
    }catch(_e){
      $expSpin.addClass('d-none');
      $exportBtn.prop('disabled', false);
      setAlert('danger','Export শুরু করা যায়নি। আবার চেষ্টা করুন।');
    }
  }

  function startPolling(){
    stopPolling();
    pollTimer = setInterval(checkStatus, 3500); // keep same cadence
    checkStatus();
  }

  async function checkStatus(){
    try{
      const url = '{{ route('exports.status') }}' + '?' + new URLSearchParams({ file: currentFile });
      const res = await fetch(url, { headers: { 'Accept':'application/json' }});
      if(!res.ok) return;
      const json = await res.json();
      if(json.status === 'ready'){
        stopPolling();
        $expSpin.addClass('d-none');
        $exportBtn.prop('disabled', false);

        const href = '{{ route('exports.download', ['file' => '___FILE___']) }}'
                      .replace('___FILE___', encodeURIComponent(currentFile));

        // Auto-download (same visible result)
        const a = document.createElement('a');
        a.href = href; a.download = currentFile; document.body.appendChild(a); a.click(); a.remove();

        if($dlLink && $dlLink.length){ $dlLink.attr('href', href).removeClass('d-none'); }
        setAlert('success','ফাইল প্রস্তুত—ডাউনলোড শুরু হয়েছে।');
      }
    }catch(_e){ /* ignore transient */ }
  }
  function stopPolling(){ if(pollTimer){ clearInterval(pollTimer); pollTimer = null; } }

  // initial state
  $exportBtn.prop('disabled', !$district.val());
  if($district.val()){ loadUpazilas($district.val()); }

  // click
  $exportBtn.on('click', function(e){
    e.preventDefault();
    if(!$district.val()) return;
    queueExport();
  });
})();
</script>
@endpush
