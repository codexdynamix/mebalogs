export const CLINIC_SHELL = `
<div class="app-shell">
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-head">
      <a class="brand" href="#" data-page="overview" aria-label="Meba Dental Clinic, Today">
        <span class="brand-mark" aria-hidden="true">M</span>
        <span class="brand-name">Meba<span>.</span><small>DENTAL CLINIC</small></span>
      </a>
      <div class="clinic-switcher" aria-label="Meba Dental Clinic">
        <span class="clinic-avatar" aria-hidden="true">M</span>
        <span class="clinic-name">Meba Dental Clinic<small>Practice workspace</small></span>
      </div>
    </div>
    <nav class="main-nav" aria-label="Main navigation">
      <p class="nav-label">Daily work</p>
      <button type="button" class="nav-item active" data-page="overview"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="3.25"/><path d="M12 3.5v2.2M12 18.3V20.5M3.5 12h2.2M18.3 12H20.5M6 6l1.6 1.6M16.4 16.4 18 18M18 6l-1.6 1.6M7.6 16.4 6 18"/></svg></span>Today</button>
      <button type="button" class="nav-item" data-page="appointments"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="4" y="5.5" width="16" height="14.5" rx="2.5"/><path d="M8 3.8v3.2M16 3.8v3.2M4 10.2h16"/></svg></span>Schedule<span class="nav-count" id="nav-appointment-count">0</span></button>
      <button type="button" class="nav-item" data-page="patients"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="8.2" r="3.1"/><path d="M5.8 19.2c.8-3 3-4.6 6.2-4.6s5.4 1.6 6.2 4.6"/></svg></span>Patients</button>
      <button type="button" class="nav-item" data-page="treatments"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M8 4.5h8l1 3.2c.8 2.6.2 4.6-1.2 6.2-.9 1-1.5 2.2-1.6 3.6-.2 2-1.2 2.5-2.2 2.5s-2-.5-2.2-2.5c-.1-1.4-.7-2.6-1.6-3.6C6.8 12.3 6.2 10.3 7 7.7L8 4.5z"/><path d="M9.2 4.5c.4 1.6 1.4 2.5 2.8 2.5s2.4-.9 2.8-2.5"/></svg></span>Treatment plans</button>
      <button type="button" class="nav-item" data-page="prescriptions"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="8" y="3.5" width="8" height="17" rx="4"/><path d="M8 12h8"/></svg></span>Prescriptions<span class="nav-count" id="nav-prescription-count">0</span></button>
      <p class="nav-label nav-label-spaced">Practice</p>
      <button type="button" class="nav-item" data-page="billing"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3.5" y="6" width="17" height="12" rx="2.2"/><path d="M3.5 10h17M7 14.2h4"/></svg></span>Billing</button>
      <button type="button" class="nav-item" data-page="accounting"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="4.5" y="3.5" width="15" height="17" rx="2.2"/><path d="M8 7.5h8M8 11.5h2M12 11.5h4M8 15.5h2M12 15.5h4"/></svg></span>Accounting</button>
      <button type="button" class="nav-item" data-page="inventory"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 8.2 12 4.5l8 3.7-8 3.6-8-3.6z"/><path d="M12 11.8v7.7M4 8.2v7.2l8 3.6 8-3.6V8.2"/></svg></span>Inventory</button>
      <button type="button" class="nav-item" data-page="reports"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 19V11M12 19V6M19 19v-7"/><path d="M4 19.5h16"/></svg></span>Reports</button>
      <button type="button" class="nav-item" data-page="team"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="9" cy="9" r="2.6"/><path d="M4.6 18.4c.6-2.4 2.2-3.7 4.4-3.7s3.8 1.3 4.4 3.7"/><circle cx="16.4" cy="9.4" r="2"/><path d="M15.6 14.8c1.5.1 2.7.9 3.3 2.4"/></svg></span>Team & access</button>
    </nav>
    <div class="sidebar-bottom">
      <button type="button" class="sign-out-button" data-action="sign-out">Sign out</button>
    </div>
  </aside>
  <button type="button" class="sidebar-backdrop" id="sidebar-backdrop" hidden aria-label="Close menu"></button>
  <main class="main-area">
    <header class="topbar">
      <button type="button" class="mobile-menu" id="mobile-menu" aria-label="Open navigation" aria-expanded="false" aria-controls="sidebar">
        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="4.5" width="17" height="15" rx="2.4"/><path d="M9 4.5v15"/></svg>
      </button>
      <div class="topbar-actions">
        <div class="billing-notification">
          <button type="button" class="billing-notification-toggle" data-billing-notifications aria-label="Billing reminders" aria-expanded="false" aria-controls="billing-notification-panel">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6.2 9.6a5.8 5.8 0 0 1 11.6 0c0 5.2 2 5.8 2 7.6H4.2c0-1.8 2-2.4 2-7.6"/><path d="M10 19.2a2 2 0 0 0 4 0"/></svg>
            <span class="billing-notification-count" id="billing-notification-count" hidden>0</span>
          </button>
          <div class="billing-notification-panel" id="billing-notification-panel" hidden role="region" aria-label="Patient payment reminders"></div>
        </div>
        <span class="today-label" id="topbar-date"></span>
        <div class="account-menu">
          <button type="button" class="account-menu-toggle" data-account-menu-toggle aria-label="Open account menu" aria-expanded="false" aria-controls="account-dropdown">
            <span class="avatar avatar-plum" data-account-avatar aria-hidden="true">MHP</span>
            <svg viewBox="0 0 16 16" aria-hidden="true"><path d="m4 6 4 4 4-4"/></svg>
          </button>
          <div class="account-dropdown" id="account-dropdown" hidden role="region" aria-label="Account options">
            <div class="account-dropdown-profile">
              <span class="avatar avatar-plum" data-account-avatar aria-hidden="true">MHP</span>
              <span><strong data-account-name>Dr. Mebalarisha H Paswet</strong><small data-account-email>clinic@mebadental.com</small><small data-account-role>Practice owner</small></span>
            </div>
            <div class="account-operator-switcher">
              <label for="operator-select">Active operator &amp; role</label>
              <select id="operator-select" class="select-control" aria-label="Switch active clinic operator"></select>
            </div>
            <div class="account-dropdown-actions">
              <button type="button" data-page="profile">Profile</button>
              <button type="button" data-page="settings">Settings</button>
              <button type="button" data-page="team">Team &amp; access</button>
              <button type="button" data-action="sign-out">Sign out</button>
            </div>
          </div>
        </div>
      </div>
    </header>
    <section class="page-content" id="page-content" aria-live="polite"></section>
    <footer class="privacy-note">Meba Dental Clinic · Records synced with practice database.</footer>
  </main>
  <nav class="tabbar" aria-label="Primary">
    <button type="button" class="tabbar-item nav-item active" data-page="overview"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3.25"/><path d="M12 3.5v2.2M12 18.3V20.5M3.5 12h2.2M18.3 12H20.5M6 6l1.6 1.6M16.4 16.4 18 18M18 6l-1.6 1.6M7.6 16.4 6 18"/></svg><span>Today</span></button>
    <button type="button" class="tabbar-item nav-item" data-page="appointments"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="5.5" width="16" height="14.5" rx="2.5"/><path d="M8 3.8v3.2M16 3.8v3.2M4 10.2h16"/></svg><span>Schedule</span></button>
    <button type="button" class="tabbar-item nav-item" data-page="patients"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8.2" r="3.1"/><path d="M5.8 19.2c.8-3 3-4.6 6.2-4.6s5.4 1.6 6.2 4.6"/></svg><span>Patients</span></button>
    <button type="button" class="tabbar-item nav-item" data-page="billing"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="6" width="17" height="12" rx="2.2"/><path d="M3.5 10h17M7 14.2h4"/></svg><span>Billing</span></button>
    <button type="button" class="tabbar-item" id="tab-more" aria-expanded="false" aria-controls="sidebar"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="6.5" cy="12" r="1.3" fill="currentColor" stroke="none"/><circle cx="12" cy="12" r="1.3" fill="currentColor" stroke="none"/><circle cx="17.5" cy="12" r="1.3" fill="currentColor" stroke="none"/></svg><span>More</span></button>
  </nav>
</div>
<div class="toast" id="app-toast" role="status" aria-live="polite" hidden></div>
<dialog class="modal" id="entry-modal" aria-labelledby="modal-title">
  <form id="entry-form" method="dialog">
    <div class="modal-heading">
      <div><p class="eyebrow" id="modal-eyebrow">New record</p><h2 id="modal-title">Add appointment</h2></div>
      <button class="modal-close" type="button" data-close-modal aria-label="Close dialog">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 7l10 10M17 7 7 17"/></svg>
      </button>
    </div>
    <div class="form-grid" id="form-fields"></div>
    <div class="form-error" id="form-error" role="alert"></div>
    <div class="modal-actions">
      <button class="button button-quiet" type="button" data-close-modal>Cancel</button>
      <button class="button inventory-open-page" type="button" id="inventory-open-page" hidden>Open product page</button>
      <button class="button button-primary" type="submit" id="form-submit">Save appointment</button>
    </div>
  </form>
</dialog>
`;
