/* Editor side of the Upcoming events block. Plain JavaScript: nothing to build. */
(function (wp) {
  var el = wp.element.createElement;
  var components = wp.components;

  wp.blocks.registerBlockType('nrdfi/upcoming-events', {
    edit: function (props) {
      var a = props.attributes;
      function set(name) {
        return function (value) {
          var change = {};
          change[name] = value;
          props.setAttributes(change);
        };
      }

      return el('div', wp.blockEditor.useBlockProps(),
        el(wp.blockEditor.InspectorControls, null,
          el(components.PanelBody, { title: 'Events' },
            el(components.SelectControl, {
              label: 'Layout',
              value: a.layout,
              options: [{ label: 'List', value: 'list' }, { label: 'Cards', value: 'cards' }],
              onChange: set('layout')
            }),
            el(components.RangeControl, { label: 'Number of events', value: a.count, min: 1, max: 30, onChange: set('count') }),
            el(components.SelectControl, {
              label: 'Which events',
              value: a.eventType,
              options: [
                { label: 'All', value: 'all' },
                { label: 'Hosted by us', value: 'hosted' },
                { label: 'Co-hosted', value: 'cohosted' },
                { label: 'Added by hand', value: 'manual' }
              ],
              onChange: set('eventType')
            }),
            el(components.ToggleControl, { label: 'Show the host of co-hosted events', checked: a.showHost, onChange: set('showHost') }),
            el(components.ToggleControl, { label: 'Featured events first', checked: a.featuredFirst, onChange: set('featuredFirst') }),
            el(components.TextControl, { label: 'Message when there are none', value: a.emptyMessage, onChange: set('emptyMessage') })
          )
        ),
        el(components.Disabled, null,
          el(wp.serverSideRender, { block: 'nrdfi/upcoming-events', attributes: a })
        )
      );
    },
    save: function () {
      return null;
    }
  });
})(window.wp);
