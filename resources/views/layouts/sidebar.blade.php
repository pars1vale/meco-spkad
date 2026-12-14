{{-- Menu dibangun dari config/menu.php, disaring per permission oleh App\Support\MenuSidebar ($menuSidebar dari View::composer). --}}
<div id="kt_app_sidebar" class="app-sidebar flex-column" data-kt-drawer="true" data-kt-drawer-name="app-sidebar"
  data-kt-drawer-activate="{default: true, lg: false}" data-kt-drawer-overlay="true" data-kt-drawer-width="250px" data-kt-drawer-direction="start"
  data-kt-drawer-toggle="#kt_app_sidebar_mobile_toggle">
  <div class="app-sidebar-wrapper">
    <div id="kt_app_sidebar_wrapper" class="hover-scroll-y my-5 my-lg-2 mx-4" data-kt-scroll="true"
      data-kt-scroll-activate="{default: false, lg: true}" data-kt-scroll-height="auto" data-kt-scroll-dependencies="#kt_app_header"
      data-kt-scroll-wrappers="#kt_app_sidebar_wrapper" data-kt-scroll-offset="5px">
      <div id="#kt_app_sidebar_menu" data-kt-menu="true" data-kt-menu-expand="false"
        class="app-sidebar-menu-primary menu menu-column menu-rounded menu-sub-indention menu-state-bullet-primary px-3 mb-5">
        @forelse ($menuSidebar as $grup)
          @if (count($grup['anak']) === 1)
            {{-- grup dengan satu anak ditampilkan sebagai tautan langsung --}}
            <div class="menu-item">
              <a href="{{ $grup['anak'][0]['url'] }}" class="menu-link {{ $grup['aktif'] ? 'active' : '' }}">
                <span class="menu-icon"><i class="ki-outline {{ $grup['ikon'] }} fs-2"></i></span>
                <span class="menu-title">{{ $grup['anak'][0]['judul'] }}</span>
              </a>
            </div>
          @else
            <div data-kt-menu-trigger="click" class="menu-item menu-accordion {{ $grup['aktif'] ? 'here show' : '' }}">
              <span class="menu-link">
                <span class="menu-icon"><i class="ki-outline {{ $grup['ikon'] }} fs-2"></i></span>
                <span class="menu-title">{{ $grup['judul'] }}</span>
                <span class="menu-arrow"></span>
              </span>
              <div class="menu-sub menu-sub-accordion">
                @foreach ($grup['anak'] as $item)
                  <div class="menu-item">
                    <a class="menu-link {{ $item['aktif'] ? 'active' : '' }}" href="{{ $item['url'] }}">
                      <span class="menu-bullet"><span class="bullet bullet-dot"></span></span>
                      <span class="menu-title">{{ $item['judul'] }}</span>
                    </a>
                  </div>
                @endforeach
              </div>
            </div>
          @endif
        @empty
          <div class="menu-item">
            <div class="menu-content text-muted fs-7">
              Belum ada menu untuk akun Anda. Hubungi admin untuk pengaturan role.
            </div>
          </div>
        @endforelse
      </div>
    </div>
  </div>
</div>
