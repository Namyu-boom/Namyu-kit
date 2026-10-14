(() => {
  const desktop = document.querySelector('.admin-global-groups');
  const mobile = document.querySelector('.admin-global-mobile');
  const closeDesktop = () => desktop?.querySelectorAll('.admin-nav-group[open]').forEach(group => { group.open=false; });
  desktop?.querySelectorAll('.admin-nav-group').forEach(group => {
    group.addEventListener('toggle', () => {
      if (group.open) desktop.querySelectorAll('.admin-nav-group[open]').forEach(other => {if(other!==group)other.open=false;});
    });
  });
  mobile?.querySelectorAll('.admin-nav-group.has-active').forEach(group => {group.open=true;});
  document.addEventListener('click', event => {
    if (!desktop?.contains(event.target)) closeDesktop();
    if (mobile && !mobile.contains(event.target)) mobile.open=false;
  });
  document.addEventListener('keydown', event => {
    if(event.key!=='Escape')return;
    const openGroup=desktop?.querySelector('.admin-nav-group[open]');
    const mobileOpen=mobile?.open;
    closeDesktop();if(mobile)mobile.open=false;
    if(mobileOpen)mobile.querySelector(':scope>summary')?.focus();
    else openGroup?.querySelector(':scope>summary')?.focus();
  });
})();
