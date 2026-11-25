<!-- ========== Start Stylesheet ========== -->
<link href="{{ asset('frontend/css/style.css') }}" rel="stylesheet" />
<link href="{{ asset('frontend/css/media.css') }}" rel="stylesheet" />
<link href="{{ asset('frontend/css/about.css') }}" rel="stylesheet" />
<link
      rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css"
      integrity="sha512-Kc323vGBEqzTmouAECnVceyQqyqdsSiqLQISBL29aUW4U/M7pSPA/gEUZQqv1cwx4OnYxTxve5UMg5GT6L4JJg=="
      crossorigin="anonymous"
      referrerpolicy="no-referrer"
    />

<style>
  .pagination-container {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 10px;
}

.pagination-info,
.pagination-dropdown,
.pagination-links {
    flex: 1;
}

.pagination {
  display: flex;
  justify-content: center;
}

.pagination a {
  padding: 8px 16px;
  margin: 0 5px;
  border: 1px solid var(--blue-color);
  color: var(--blue-color);
  text-decoration: none;
  border-radius: 4px;
  cursor: pointer;
}
.pagination .active {
  background-color: var(--blue-color);
  color: var(--white-color);
  padding: 7px 16px;
  margin: 0 5px; 
  margin-top: -6px;
  border-radius: 4px;
}

.npc_pagination a:hover {
  background-color: var(--blue-color);
  color: var(--white-color);
}

.npc__lang-switch {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  color: inherit;
  text-decoration: none;
}

.npc__lang-switch-label {
  font-size: 0.8rem;
  opacity: 0.6;
}

.npc__lang-switch:not(.is-nepali) .npc__lang-switch-label:first-child,
.npc__lang-switch.is-nepali .npc__lang-switch-label:last-child {
  opacity: 1;
  font-weight: 700;
}

.npc__lang-switch-track {
  position: relative;
  width: 34px;
  height: 18px;
  border-radius: 999px;
  background-color: var(--primary-color);
  transition: background-color 0.2s ease;
}

.npc__lang-switch-thumb {
  position: absolute;
  top: 2px;
  left: 2px;
  width: 14px;
  height: 14px;
  border-radius: 50%;
  background-color: var(--white-color);
  transition: transform 0.2s ease;
}

.npc__lang-switch.is-nepali .npc__lang-switch-track {
  background-color: var(--secondary-color);
}

.npc__lang-switch.is-nepali .npc__lang-switch-thumb {
  transform: translateX(16px);
}

.npc__auth-header-actions {
  display: flex;
  align-items: center;
  gap: 1rem;
}

.npc__back-site {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  padding: 0.5rem 1rem;
  border-radius: 999px;
  background-color: var(--primary-color);
  color: var(--white-color);
  font-size: 0.85rem;
  font-weight: 600;
  white-space: nowrap;
  text-decoration: none;
  transition: background-color 0.2s ease;
}

.npc__back-site:hover {
  background-color: var(--secondary-color);
}

@media screen and (min-width: 1024px) {
  .npc__footer-grid--3 {
    grid-template-columns: 2fr 1fr 1.5fr;
  }
}

@media screen and (max-width: 600px) {
  .npc__auth-header-actions {
    flex-direction: column-reverse;
    align-items: flex-end;
    gap: 0.5rem;
  }

  .npc__back-site {
    padding: 0.4rem 0.7rem;
  }

  .npc__back-site span {
    display: none;
  }

  .npc__header-middle-nav .npc__logo-wrapper {
    height: 4rem;
  }

  .npc__header-middle-nav .npc__header-title {
    font-size: 0.95rem;
    padding: 0 0.5rem;
  }
}

.npc__auth-alert--success {
  border-color: rgba(25, 135, 84, 0.3);
  background: rgba(25, 135, 84, 0.08);
  color: #146c43;
}

.npc__auth-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  flex-wrap: wrap;
}

.npc__auth-link,
.npc__auth-link-button {
  color: var(--primary-color);
  font-weight: 600;
  font-size: 0.875rem;
  text-decoration: none;
}

.npc__auth-link:hover,
.npc__auth-link-button:hover {
  text-decoration: underline;
}

.npc__auth-link-button {
  padding: 0;
  border: none;
  background: none;
  font-family: inherit;
  cursor: pointer;
}

.npc__auth-switch {
  margin-top: 1.5rem;
  text-align: center;
  font-size: 0.875rem;
  color: #6c757d;
}

.npc__auth-hint {
  display: block;
  margin-top: 0.35rem;
  font-size: 0.78rem;
  color: #6c757d;
}

.npc__auth-otp {
  letter-spacing: 0.5em;
  font-size: 1.15rem;
  font-weight: 700;
}

/* Login page: council bank account card under the sign-in box */
.npc__auth--stacked { flex-direction: column; gap: 1.5rem; }
.npc__bank {
    display: flex; flex-wrap: wrap; gap: 1.5rem; align-items: center;
    width: 100%; max-width: 960px; padding: 1.5rem;
    background: #fff; border-radius: 20px; border-top: 4px solid #003893;
    box-shadow: 0 12px 32px rgba(0, 32, 84, 0.08);
}
.npc__bank-qr { flex: 0 0 280px; max-width: 100%; border: 1px solid #e3e8f4; border-radius: 12px; overflow: hidden; background: #fff; }
.npc__bank-qr img { display: block; width: 100%; height: auto; }
.npc__bank-body { flex: 1 1 300px; min-width: 0; }
.npc__bank-body h3 { font-size: 1.2rem; font-weight: 700; color: #003893; margin-bottom: .35rem; }
.npc__bank-body h3 i { margin-right: .35rem; }
.npc__bank-body p { color: #5b6475; font-size: .92rem; margin-bottom: 1rem; }
.npc__bank-details { display: grid; grid-template-columns: max-content 1fr; gap: .45rem 1rem; margin-bottom: 1rem; font-size: .95rem; }
.npc__bank-details dt { color: #6b7280; font-weight: 500; }
.npc__bank-details dd { margin: 0; font-weight: 600; color: #1f2937; word-break: break-word; }
.npc__bank-number { font-family: SFMono-Regular, Menlo, Consolas, monospace; letter-spacing: .04em; }
.npc__bank-copy {
    margin-left: .5rem; padding: .15rem .55rem; border: 1px solid #c7d0e3; border-radius: 6px;
    background: #f5f7fb; color: #003893; font-size: .8rem; cursor: pointer; vertical-align: middle;
}
.npc__bank-copy:hover, .npc__bank-copy:focus-visible { background: #e8eefb; }
@media (max-width: 575.98px) {
    .npc__bank { padding: 1.1rem; }
    .npc__bank-qr { flex-basis: 100%; }
    .npc__bank-details { grid-template-columns: 1fr; gap: .1rem; }
    .npc__bank-details dd { margin-bottom: .4rem; }
}
</style>