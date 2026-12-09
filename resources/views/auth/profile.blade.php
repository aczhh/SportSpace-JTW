@php
$userData = Auth::user();
$success  = session('success');
$error    = session('error');
@endphp

@include('layout.header')

<main class="flex-1 bg-snow pt-28 pb-16">
  <div class="mx-auto max-w-xl px-4 sm:px-6">

    <!-- Header -->
    <div class="mb-8">
      <h1 class="text-3xl font-extrabold tracking-tight text-ink">Pengaturan Profil</h1>
      <p class="mt-1 text-steel">Kelola informasi akun SportSpace kamu.</p>
    </div>

    <!-- Pesan -->
    @if ($success)
      <div class="mb-6 flex items-center gap-3 rounded-xl border border-green-200 bg-green-50 p-4 text-sm font-semibold text-green-800">
        <span class="material-symbols-outlined text-[20px]">check_circle</span>
        {{ $success }}
      </div>
    @endif
    @if ($error)
      <div class="mb-6 flex items-center gap-3 rounded-xl border border-red-200 bg-red-50 p-4 text-sm font-semibold text-red-700">
        <span class="material-symbols-outlined text-[20px]">error</span>
        {{ $error }}
      </div>
    @endif

    <!-- Card Info Akun -->
    <div class="mb-6 rounded-2xl border border-black/10 bg-white p-6 shadow-sm">
      <div class="flex items-center gap-4 mb-6">
        @if ($userData?->avatar_url)
          <img id="avatar-current" src="{{ $userData->avatar_url }}" alt="{{ $userData->name }}"
               class="h-16 w-16 rounded-full object-cover shadow border border-black/10">
        @else
          <span class="flex h-16 w-16 items-center justify-center rounded-full bg-brand text-ink text-2xl font-extrabold shadow">
            {{ mb_strtoupper(mb_substr($userData?->name ?? 'U', 0, 1)) }}
          </span>
        @endif
        <div>
          <p class="text-xl font-extrabold text-ink">{{ $userData?->name ?? '' }}</p>
          <p class="text-sm text-steel">{{ $userData?->email ?? '' }}</p>
          <span class="inline-block mt-1 rounded-full bg-brand/15 px-3 py-0.5 text-xs font-bold text-ink uppercase">
            {{ $userData?->role ?? 'customer' }}
          </span>
        </div>
      </div>

      <!-- Form Update Profil & Avatar -->
      <form action="/profile" method="POST" enctype="multipart/form-data">
        @csrf
        <div class="flex flex-col gap-1.5 mb-4">
          <label for="profile-name" class="text-sm font-bold text-ink">Nama Lengkap</label>
          <input id="profile-name" name="name" type="text" required
                 value="{{ $userData?->name ?? '' }}"
                 maxlength="100"
                 class="w-full rounded-xl border border-black/10 bg-snow px-4 py-3 text-sm text-ink outline-none focus:ring-2 focus:ring-brand">
        </div>

        <div class="flex flex-col gap-1.5 mb-4">
          <label for="profile-avatar" class="text-sm font-bold text-ink">
            Foto Profil <span class="font-normal text-steel">(opsional, jpg/png/webp, maks 2MB)</span>
          </label>
          <label for="profile-avatar"
                 class="flex cursor-pointer items-center gap-3 rounded-xl border-2 border-dashed border-black/15 bg-snow px-4 py-3 text-sm text-steel transition hover:border-brand hover:bg-brand/5">
            <span class="material-symbols-outlined text-[20px] text-steel/60">upload_file</span>
            <span id="profile-avatar-name" class="truncate">Pilih foto profil baru...</span>
          </label>
          <input id="profile-avatar" name="avatar" type="file" accept="image/jpeg,image/png,image/webp"
                 class="sr-only" onchange="previewAvatar(this)">
          <div class="mt-1">
            <canvas id="profile-crop-canvas"
                    style="display: none; max-width: 100%; touch-action: none; border-radius: 12px; border: 1px solid rgba(0,0,0,0.1);"></canvas>
            <p id="profile-crop-hint" style="display: none;" class="mt-1 text-xs text-steel">
              Geser atau tarik sudut hijau untuk memilih bagian foto profil.
            </p>
          </div>
        </div>

        <div class="flex flex-col gap-1.5 mb-6">
          <label class="text-sm font-bold text-ink">Email</label>
          <input type="email" disabled
                 value="{{ $userData?->email ?? '' }}"
                 class="w-full rounded-xl border border-black/10 bg-black/5 px-4 py-3 text-sm text-steel cursor-not-allowed">
          <p class="text-xs text-steel">Email tidak dapat diubah.</p>
        </div>

        <button type="submit"
                class="flex items-center justify-center gap-2 rounded-xl bg-brand px-6 py-3 text-sm font-bold text-ink shadow-md transition hover:bg-brand-hover">
          <span class="material-symbols-outlined text-[18px]">save</span>
          Simpan Perubahan
        </button>
      </form>
    </div>

    <!-- Logout -->
    <div class="rounded-2xl border border-red-200 bg-red-50 p-5">
      <h3 class="font-bold text-red-700 mb-1 flex items-center gap-2">
        <span class="material-symbols-outlined text-[18px]">logout</span>
        Keluar dari Akun
      </h3>
      <p class="text-sm text-red-600 mb-4">Sesi kamu akan diakhiri dan kamu perlu login kembali.</p>
      <form action="/logout" method="POST">
        @csrf
        <button type="submit"
                class="rounded-xl bg-red-500 px-5 py-2.5 text-sm font-bold text-white transition hover:bg-red-600">
          Logout Sekarang
        </button>
      </form>
    </div>

  </div>
</main>

<script>
  function previewAvatar(input) {
    const label  = document.getElementById('profile-avatar-name');
    const canvas = document.getElementById('profile-crop-canvas');
    const hint   = document.getElementById('profile-crop-hint');
    initInlineCropper(input, canvas, label, hint, { lockSquare: true });
  }
</script>

@include('layout.footer')
