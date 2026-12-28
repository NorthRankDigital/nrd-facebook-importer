/* "Choose from media library" for the default picture. */
(function () {
  var pick = document.getElementById('nrdfi-pick');
  if (!pick || !window.wp || !wp.media) {
    return;
  }
  var url = document.getElementById('nrdfi-image');
  var id = document.getElementById('nrdfi-image-id');
  var preview = document.getElementById('nrdfi-image-preview');
  var frame;

  function set(address, attachment) {
    url.value = address;
    id.value = attachment;
    preview.src = address;
    preview.hidden = !address;
  }

  pick.addEventListener('click', function () {
    if (!frame) {
      frame = wp.media({ title: 'Picture for events without one', library: { type: 'image' }, multiple: false });
      frame.on('select', function () {
        var chosen = frame.state().get('selection').first().toJSON();
        set(chosen.url, chosen.id);
      });
    }
    frame.open();
  });
  document.getElementById('nrdfi-unpick').addEventListener('click', function () {
    set('', 0);
  });
})();
