@extends('layouts.app')

@section('content')
<div class="container mx-auto">
  <h1 class="text-2xl font-semibold mb-4">VDP সদস্য এক্সপোর্ট</h1>

  <form id="export-form" action="{{ route('members.export.download') }}" method="GET" class="space-y-4">
    @csrf

    {{-- District --}}
    <div>
      <label class="block mb-1 font-medium">জেলা (আবশ্যিক)</label>
      <select name="district_id" id="district_id" class="form-select w-full" required>
        <option value="">-- জেলা নির্বাচন করুন --</option>
        @foreach($districts as $d)
          <option value="{{ $d->id }}">{{ $d->name }}</option>
        @endforeach
      </select>
    </div>

    {{-- Upazila (optional) --}}
    <div>
      <label class="block mb-1 font-medium">উপজেলা (ঐচ্ছিক)</label>
      <select name="upazila_id" id="upazila_id" class="form-select w-full" disabled>
        <option value="">-- উপজেলা নির্বাচন করুন (ডিস্ট্রিক্ট সিলেক্ট করুন) --</option>
      </select>
      <small class="text-gray-500">উপজেলা না দিলে: জেলার সব উপজেলার জন্য ট্যাব-সহ একটি ফাইল পাবেন।</small>
    </div>

    <div class="pt-2">
      <button type="submit" class="btn btn-primary">
        এক্সেল এক্সপোর্ট
      </button>
    </div>
  </form>
</div>

{{-- Simple JS for dependent dropdown --}}
<script>
document.getElementById('district_id').addEventListener('change', async function () {
  const d = this.value;
  const upa = document.getElementById('upazila_id');
  upa.innerHTML = '<option value="">লোড হচ্ছে...</option>';
  upa.disabled = true;

  if(!d) {
    upa.innerHTML = '<option value="">-- উপজেলা নির্বাচন করুন (ডিস্ট্রিক্ট সিলেক্ট করুন) --</option>';
    return;
  }

  try {
    const res = await fetch(`{{ route('members.export.upazilas') }}?district_id=${encodeURIComponent(d)}`, {
      headers: {'X-Requested-With':'XMLHttpRequest'}
    });
    const data = await res.json();

    let opts = '<option value="">-- সব উপজেলা (ঐচ্ছিক) --</option>';
    data.forEach(u => {
      opts += `<option value="${u.id}">${u.name}</option>`;
    });
    upa.innerHTML = opts;
    upa.disabled = false;
  } catch (e) {
    upa.innerHTML = '<option value="">লোড করা যাচ্ছে না</option>';
    upa.disabled = true;
  }
});
</script>
@endsection
