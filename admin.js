document.addEventListener('DOMContentLoaded', function () {
  var phoneInput = document.getElementById('mdbb_phone');
  if (phoneInput) {
    phoneInput.addEventListener('input', function () {
      var digits = phoneInput.value.replace(/\D/g, '').slice(0, 10);
      var parts = [];
      if (digits.length > 0) {
        parts.push(digits.slice(0, 3));
      }
      if (digits.length >= 4) {
        parts.push(digits.slice(3, 6));
      }
      if (digits.length >= 7) {
        parts.push(digits.slice(6, 10));
      }
      phoneInput.value = parts.join('-');
    });
  }

  var mdFilesInput    = document.getElementById('mdbb_md_files');
  var mdPagesList     = document.getElementById('mdbb_md_pages_list');
  var selectAllPages  = document.getElementById('mdbb_select_all_pages');
  var mdSelectionModeInput = document.getElementById('mdbb_md_selection_mode');
  var tsvTextarea     = document.getElementById('mdbb_service_pages_textarea');
  var homeTextarea     = document.getElementById('mdbb_home_textarea');
  var aboutTextarea    = document.getElementById('mdbb_about_textarea');
  var supportingTextarea = document.getElementById('mdbb_supporting_pages_textarea');

  function getAllPageCheckboxes() {
    var list = Array.prototype.slice.call(document.querySelectorAll('.mdbb-page-target, .mdbb-md-file, .mdbb-tsv-row, .mdbb-supporting-tsv-row'));
    return list.filter(function(checkbox) {
      var p = checkbox.closest('p');
      if (p && p.style.display === 'none') {
        return false;
      }
      return true;
    });
  }

  function refreshSelectAllState() {
    if (!selectAllPages) {
      return;
    }
    var checkboxes = getAllPageCheckboxes();
    if (checkboxes.length === 0) {
      selectAllPages.checked = true;
      selectAllPages.indeterminate = false;
      return;
    }
    var checkedCount = checkboxes.filter(function (checkbox) { return checkbox.checked; }).length;
    selectAllPages.checked = checkedCount === checkboxes.length;
    selectAllPages.indeterminate = checkedCount > 0 && checkedCount < checkboxes.length;
  }

  function toggleMarkdownFileState() {
    var markdownTarget = document.querySelector('.mdbb-page-target[value="markdown"]');
    var isEnabled = !markdownTarget || markdownTarget.checked;
    var mdFileCheckboxes = document.querySelectorAll('.mdbb-md-file, .mdbb-tsv-row, .mdbb-supporting-tsv-row');
    mdFileCheckboxes.forEach(function (checkbox) {
      checkbox.disabled = !isEnabled;
    });
    if (mdPagesList) {
      mdPagesList.style.opacity = isEnabled ? '1' : '0.6';
    }
  }

  window.uploadedHasHome = false;
  window.uploadedHasAbout = false;

  window.uploadedHasHome = false;
  window.uploadedHasAbout = false;
  window.uploadedFilesClassifications = {};

  function scanUploadedFiles(callback) {
    var files = (mdFilesInput && mdFilesInput.files) ? Array.prototype.slice.call(mdFilesInput.files) : [];
    if (files.length === 0) {
      window.uploadedHasHome = false;
      window.uploadedHasAbout = false;
      window.uploadedFilesClassifications = {};
      if (callback) callback();
      return;
    }

    var pending = files.length;
    var foundHome = false;
    var foundAbout = false;
    window.uploadedFilesClassifications = {};

    files.forEach(function(file, index) {
      var name = file.name.toLowerCase();
      var classification = 'service';
      if (name.indexOf('homepage') !== -1) {
        foundHome = true;
        classification = 'home';
      } else if (name.indexOf('about') !== -1) {
        foundAbout = true;
        classification = 'about';
      } else if (name.indexOf('supporting') !== -1 || name.indexOf('supportive') !== -1) {
        classification = 'supporting';
      }
      window.uploadedFilesClassifications[index] = classification;

      // Check content for .md, .tsv, .txt files under 1MB
      if (file.size < 1024 * 1024 && (name.endsWith('.md') || name.endsWith('.tsv') || name.endsWith('.txt'))) {
        var reader = new FileReader();
        reader.onload = function(e) {
          var text = e.target.result || '';
          if (name.endsWith('.md')) {
            if (text.match(/\*\*\s*homepage/i) || text.match(/page_type:\s*homepage/i)) {
              foundHome = true;
              window.uploadedFilesClassifications[index] = 'home';
            } else if (text.match(/\*\*About Us\*\*/i) || text.match(/page_type:\s*about/i)) {
              foundAbout = true;
              window.uploadedFilesClassifications[index] = 'about';
            } else if (text.match(/page_type:\s*supporting/i) || text.match(/benefit\s+\d+\s+h3/i) || text.match(/problem\s+solution\s+h2/i)) {
              window.uploadedFilesClassifications[index] = 'supporting';
            }
          } else {
            var lowerText = text.toLowerCase();
            if (lowerText.indexOf('homepage') !== -1) {
              foundHome = true;
              window.uploadedFilesClassifications[index] = 'home';
            } else if (lowerText.indexOf('about') !== -1) {
              foundAbout = true;
              window.uploadedFilesClassifications[index] = 'about';
            }
          }
          pending--;
          if (pending === 0) {
            window.uploadedHasHome = foundHome;
            window.uploadedHasAbout = foundAbout;
            if (callback) callback();
          }
        };
        reader.onerror = function() {
          pending--;
          if (pending === 0) {
            window.uploadedHasHome = foundHome;
            window.uploadedHasAbout = foundAbout;
            if (callback) callback();
          }
        };
        reader.readAsText(file);
      } else {
        pending--;
        if (pending === 0) {
          window.uploadedHasHome = foundHome;
          window.uploadedHasAbout = foundAbout;
          if (callback) callback();
        }
      }
    });
  }

  function parseTSV(text) {
    if (!text) {
      return [];
    }

    var rows = [];
    var row = [];
    var col = '';
    var inQuotes = false;

    for (var i = 0; i < text.length; i++) {
      var c = text[i];
      var next = text[i + 1];

      if (inQuotes) {
        if (c === '"') {
          if (next === '"') {
            col += '"';
            i++;
          } else {
            inQuotes = false;
          }
        } else {
          col += c;
        }
      } else {
        if (c === '"') {
          inQuotes = true;
        } else if (c === '\t') {
          row.push(col);
          col = '';
        } else if (c === '\r') {
          if (next === '\n') {
            i++;
          }
          row.push(col);
          rows.push(row);
          row = [];
          col = '';
        } else if (c === '\n') {
          row.push(col);
          rows.push(row);
          row = [];
          col = '';
        } else {
          col += c;
        }
      }
    }
    if (col || row.length > 0) {
      row.push(col);
      rows.push(row);
    }

    if (rows.length < 2) {
      return [];
    }

    var header = rows[0].map(function (h) {
      return h.trim().toLowerCase();
    });

    var pageTitleIndex = header.indexOf('pagetitle');
    if (pageTitleIndex === -1) {
      pageTitleIndex = header.indexOf('page title');
    }
    if (pageTitleIndex === -1) {
      pageTitleIndex = header.indexOf('page_title');
    }
    if (pageTitleIndex === -1) {
      pageTitleIndex = 0;
    }

    var pages = [];
    for (var i = 1; i < rows.length; i++) {
      var cols = rows[i];
      var hasData = cols.some(function (cell) {
        return cell.trim() !== '';
      });
      if (!hasData) {
        continue;
      }

      var title = cols[pageTitleIndex] ? cols[pageTitleIndex].trim() : '';
      if (!title) {
        title = cols[0] ? cols[0].trim() : 'Unnamed TSV Row';
      }
      pages.push({
        title: title,
        index: i - 1
      });
    }
    return pages;
  }

  function debounce(func, wait) {
    var timeout;
    return function () {
      var context = this, args = arguments;
      clearTimeout(timeout);
      timeout = setTimeout(function () {
        func.apply(context, args);
      }, wait);
    };
  }

  // Find the sortable row the pointer is currently above (the one whose vertical
  // midpoint is just below the cursor) so we know where to insert the dragged row.
  function mdbbGetDragAfterElement(container, y) {
    var rows = Array.prototype.slice.call(
      container.querySelectorAll('.mdbb-sortable-row:not(.mdbb-dragging)')
    );
    var closest = { offset: Number.NEGATIVE_INFINITY, element: null };
    rows.forEach(function (child) {
      var box = child.getBoundingClientRect();
      var offset = y - box.top - box.height / 2;
      if (offset < 0 && offset > closest.offset) {
        closest = { offset: offset, element: child };
      }
    });
    return closest.element;
  }

  // Rewrite the visible "1.", "2." order numbers on the sortable rows to match
  // their current DOM order.
  function mdbbRenumber(container) {
    var rows = container.querySelectorAll('.mdbb-sortable-row');
    Array.prototype.forEach.call(rows, function (row, i) {
      var num = row.querySelector('.mdbb-order-num');
      if (num) {
        num.textContent = (i + 1) + '.';
      }
    });
  }

  // Enable drag-and-drop reordering of the .mdbb-sortable-row children of a
  // container. Because form controls serialize in DOM order and the server honors
  // the submitted order of mdbb_generate_md_files[] (custom selection mode), simply
  // moving the row nodes here is enough to change the generated page order.
  // onReorder (optional) is called after every move so callers can renumber.
  function mdbbMakeSortable(container, onReorder) {
    var dragEl = null;

    container.addEventListener('dragstart', function (e) {
      var row = e.target.closest ? e.target.closest('.mdbb-sortable-row') : null;
      if (!row || !container.contains(row)) {
        return;
      }
      dragEl = row;
      row.classList.add('mdbb-dragging');
      if (e.dataTransfer) {
        e.dataTransfer.effectAllowed = 'move';
        try { e.dataTransfer.setData('text/plain', ''); } catch (err) {}
      }
    });

    container.addEventListener('dragend', function () {
      if (dragEl) {
        dragEl.classList.remove('mdbb-dragging');
        dragEl = null;
      }
      if (typeof onReorder === 'function') {
        onReorder();
      }
    });

    container.addEventListener('dragover', function (e) {
      if (!dragEl) {
        return;
      }
      e.preventDefault();
      if (e.dataTransfer) {
        e.dataTransfer.dropEffect = 'move';
      }
      var after = mdbbGetDragAfterElement(container, e.clientY);
      if (after == null) {
        container.appendChild(dragEl);
      } else if (after !== dragEl) {
        container.insertBefore(dragEl, after);
      }
      if (typeof onReorder === 'function') {
        onReorder();
      }
    });

    container.addEventListener('drop', function (e) {
      if (dragEl) {
        e.preventDefault();
      }
    });
  }

  var MDBB_ORDER_KEY = 'mdbb_md_file_order';

  // Read the saved service-page filename order: localStorage first (written at
  // submit, authoritative for this browser), then the server-persisted value.
  function mdbbReadSavedServiceOrder() {
    try {
      var raw = window.localStorage ? localStorage.getItem(MDBB_ORDER_KEY) : null;
      if (raw) {
        var parsed = JSON.parse(raw);
        if (Array.isArray(parsed) && parsed.length) { return parsed; }
      }
    } catch (e) {}
    return (window.mdbb_ajax && Array.isArray(mdbb_ajax.md_file_order)) ? mdbb_ajax.md_file_order : [];
  }

  // Capture the current on-screen order of uploaded service files (by filename)
  // into localStorage so it survives the post-generation reload + re-selection.
  function mdbbSaveServiceOrder() {
    if (!mdPagesList || !mdFilesInput || !mdFilesInput.files) { return; }
    var container = mdPagesList.querySelector('.mdbb-cat-items[data-cat="service"]');
    if (!container) { return; }
    var names = [];
    var rows = container.querySelectorAll('.mdbb-sortable-row');
    Array.prototype.forEach.call(rows, function (row) {
      var cb = row.querySelector('input.mdbb-md-file');
      if (!cb) { return; }
      var f = mdFilesInput.files[parseInt(cb.value, 10)];
      if (f && f.name) { names.push(f.name); }
    });
    if (names.length) {
      try { localStorage.setItem(MDBB_ORDER_KEY, JSON.stringify(names)); } catch (e) {}
    }
  }

  function renderServicePagesList() {
    if (!mdPagesList) {
      return;
    }

    var files = (mdFilesInput && mdFilesInput.files) ? Array.prototype.slice.call(mdFilesInput.files) : [];
    
    var tsvText = tsvTextarea ? tsvTextarea.value : '';
    var tsvPages = parseTSV(tsvText);

    var supportingText = supportingTextarea ? supportingTextarea.value : '';
    var supportingPages = parseTSV(supportingText);

    var hasHomeText = homeTextarea ? homeTextarea.value.trim() !== '' : false;
    var hasAboutText = aboutTextarea ? aboutTextarea.value.trim() !== '' : false;

    // Group items into categories
    var categoryItems = {
      home: [],
      about: [],
      service: [],
      supporting: []
    };

    // Add Textarea Home
    if (hasHomeText) {
      categoryItems.home.push({
        type: 'textarea-home',
        label: 'Home Page (from Textarea)',
        checkboxName: 'mdbb_generate_targets[]',
        checkboxValue: 'home',
        checkboxClass: 'mdbb-page-target'
      });
    }

    // Add Textarea About
    if (hasAboutText) {
      categoryItems.about.push({
        type: 'textarea-about',
        label: 'About Us Page (from Textarea)',
        checkboxName: 'mdbb_generate_targets[]',
        checkboxValue: 'about-us',
        checkboxClass: 'mdbb-page-target'
      });
    }

    // Add Textarea Service TSV Rows
    tsvPages.forEach(function(page) {
      categoryItems.service.push({
        type: 'textarea-tsv',
        label: page.title + ' (from Textarea)',
        checkboxName: 'mdbb_generate_tsv_rows[]',
        checkboxValue: String(page.index),
        checkboxClass: 'mdbb-tsv-row'
      });
    });

    // Add Textarea Supporting TSV Rows
    supportingPages.forEach(function(page) {
      categoryItems.supporting.push({
        type: 'textarea-supporting-tsv',
        label: page.title + ' (from Textarea)',
        checkboxName: 'mdbb_generate_supporting_tsv_rows[]',
        checkboxValue: String(page.index),
        checkboxClass: 'mdbb-supporting-tsv-row'
      });
    });

    // Add Uploaded Files
    files.forEach(function(file, index) {
      var classification = window.uploadedFilesClassifications[index] || 'service';
      categoryItems[classification].push({
        type: 'file',
        label: file.name,
        checkboxName: 'mdbb_generate_md_files[]',
        checkboxValue: String(index),
        checkboxClass: 'mdbb-md-file'
      });
    });

    // Restore the service page order saved on the last generation, so re-selecting
    // the same files reproduces the drag-and-drop order instead of the browser's
    // alphabetical order. Files not in the saved list keep their current order.
    // localStorage (written at submit) is authoritative for the same browser; the
    // server-persisted value is a fallback for fresh loads / other browsers.
    var savedOrder = mdbbReadSavedServiceOrder();
    if (savedOrder.length) {
      var orderRank = function(item) {
        if (item.type !== 'file') { return Number.MAX_SAFE_INTEGER; }
        var i = savedOrder.indexOf(item.label);
        return i === -1 ? Number.MAX_SAFE_INTEGER : i;
      };
      categoryItems.service.sort(function(a, b) { return orderRank(a) - orderRank(b); });
    }

    mdPagesList.innerHTML = '';

    // Calculate total pages across all categories
    var totalPages = categoryItems.home.length + categoryItems.about.length + categoryItems.service.length + categoryItems.supporting.length;
    
    if (totalPages === 0) {
      var emptyState = document.createElement('p');
      emptyState.textContent = 'No files or textarea data provided yet.';
      emptyState.style.margin = '4px 0 10px';
      mdPagesList.appendChild(emptyState);
      refreshSelectAllState();
      return;
    }

    if (mdSelectionModeInput) {
      mdSelectionModeInput.value = 'custom';
    }

    // Categories definition for rendering
    var categories = [
      { key: 'home', title: 'Home' },
      { key: 'about', title: 'About' },
      { key: 'service', title: 'Service pages' },
      { key: 'supporting', title: 'Supporting pages' }
    ];

    categories.forEach(function(cat) {
      var items = categoryItems[cat.key];
      var count = items.length;

      // Service pages are drag-sortable; the order set here is submitted and used
      // as the page generation order (first = oldest, so first appears first).
      var sortable = (cat.key === 'service');

      var catHeading = document.createElement('p');
      catHeading.style.margin = '12px 0 6px';
      var headingText = '<strong>' + cat.title + ' (' + count + ')</strong>';
      if (sortable && count > 1) {
        headingText += ' <span class="mdbb-sort-hint">— drag to reorder</span>';
      }
      catHeading.innerHTML = headingText;
      mdPagesList.appendChild(catHeading);

      if (count === 0) {
        var emptyMsg = document.createElement('p');
        emptyMsg.textContent = 'No pages in this category.';
        emptyMsg.style.margin = '2px 0 4px 12px';
        emptyMsg.style.color = '#64748b';
        emptyMsg.style.fontSize = '0.9rem';
        emptyMsg.style.fontStyle = 'italic';
        mdPagesList.appendChild(emptyMsg);
      } else {
        var itemsContainer = document.createElement('div');
        itemsContainer.className = 'mdbb-cat-items';
        itemsContainer.setAttribute('data-cat', cat.key);
        mdPagesList.appendChild(itemsContainer);

        items.forEach(function(item) {
          var row = document.createElement('p');
          row.style.margin = '4px 0 4px 12px';
          // Only uploaded .md files carry an order the server can honor.
          var rowSortable = sortable && item.type === 'file';
          if (rowSortable) {
            row.className = 'mdbb-sortable-row';
            row.setAttribute('draggable', 'true');
            var orderNum = document.createElement('span');
            orderNum.className = 'mdbb-order-num';
            row.appendChild(orderNum);
            var handle = document.createElement('span');
            handle.className = 'mdbb-drag-handle';
            handle.textContent = '⠿';
            handle.setAttribute('aria-hidden', 'true');
            row.appendChild(handle);
          }
          var label = document.createElement('label');
          var checkbox = document.createElement('input');
          checkbox.type = 'checkbox';
          checkbox.name = item.checkboxName;
          checkbox.value = item.checkboxValue;
          checkbox.className = item.checkboxClass;
          checkbox.checked = true;
          checkbox.addEventListener('change', refreshSelectAllState);
          label.appendChild(checkbox);
          label.appendChild(document.createTextNode(' ' + item.label));
          row.appendChild(label);
          itemsContainer.appendChild(row);
        });

        if (sortable) {
          mdbbMakeSortable(itemsContainer, function () {
            mdbbRenumber(itemsContainer);
          });
          mdbbRenumber(itemsContainer);
        }
      }
    });

    toggleMarkdownFileState();
    refreshSelectAllState();
  }

  if (mdFilesInput) {
    var mdFilesClearBtn = document.getElementById('mdbb_md_files_clear');
    var toggleMdFilesClear = function() {
      if (mdFilesClearBtn) {
        mdFilesClearBtn.style.display = (mdFilesInput.files && mdFilesInput.files.length > 0) ? 'inline-block' : 'none';
      }
    };
    mdFilesInput.addEventListener('change', function() {
      toggleMdFilesClear();
      scanUploadedFiles(renderServicePagesList);
    });
    if (mdFilesClearBtn) {
      mdFilesClearBtn.addEventListener('click', function() {
        mdFilesInput.value = '';
        toggleMdFilesClear();
        scanUploadedFiles(renderServicePagesList);
      });
    }
    toggleMdFilesClear();
  }

  if (tsvTextarea) {
    var debouncedRender = debounce(renderServicePagesList, 300);
    tsvTextarea.addEventListener('input', debouncedRender);
    tsvTextarea.addEventListener('change', renderServicePagesList);
  }

  if (supportingTextarea) {
    var debouncedSupportingRender = debounce(renderServicePagesList, 300);
    supportingTextarea.addEventListener('input', debouncedSupportingRender);
    supportingTextarea.addEventListener('change', renderServicePagesList);
  }

  if (homeTextarea) {
    var debouncedHome = debounce(renderServicePagesList, 300);
    homeTextarea.addEventListener('input', debouncedHome);
    homeTextarea.addEventListener('change', renderServicePagesList);
  }

  if (aboutTextarea) {
    var debouncedAbout = debounce(renderServicePagesList, 300);
    aboutTextarea.addEventListener('input', debouncedAbout);
    aboutTextarea.addEventListener('change', renderServicePagesList);
  }

  // Run initial render on load
  scanUploadedFiles(renderServicePagesList);

  var pageTargets = document.querySelectorAll('.mdbb-page-target');
  pageTargets.forEach(function (checkbox) {
    checkbox.addEventListener('change', function () {
      toggleMarkdownFileState();
      refreshSelectAllState();
    });
  });

  if (selectAllPages) {
    selectAllPages.addEventListener('change', function () {
      var checkboxes = getAllPageCheckboxes();
      checkboxes.forEach(function (checkbox) {
        if (!checkbox.disabled) {
          checkbox.checked = selectAllPages.checked;
        }
      });
      refreshSelectAllState();
    });
  }

  // Copy Header Services JSON
  var copyServicesBtn = document.getElementById('mdbb_copy_header_services_json');
  if (copyServicesBtn) {
    copyServicesBtn.addEventListener('click', function() {
      var statusSpan = document.getElementById('mdbb_copy_services_status');
      var hiddenTextarea = document.getElementById('mdbb_header_services_json_val');
      var jsonText = hiddenTextarea ? hiddenTextarea.value : '';
      
      statusSpan.style.display = 'inline';
      statusSpan.textContent = 'Copying...';
      statusSpan.style.color = '#666';

      var onSuccess = function() {
          statusSpan.textContent = 'Copied to clipboard!';
          statusSpan.style.color = 'green';
          setTimeout(function() {
            statusSpan.style.display = 'none';
          }, 3000);
      };
      
      var onError = function(err) {
          console.error('Could not copy text: ', err);
          statusSpan.textContent = 'Failed to copy to clipboard: ' + err;
          statusSpan.style.color = 'red';
      };

      if (jsonText) {
          if (navigator.clipboard && navigator.clipboard.writeText) {
              navigator.clipboard.writeText(jsonText).then(onSuccess, onError);
          } else {
              try {
                  var textarea = document.createElement('textarea');
                  textarea.value = jsonText;
                  textarea.style.position = 'fixed';
                  textarea.style.left = '-9999px';
                  textarea.style.top = '0';
                  document.body.appendChild(textarea);
                  textarea.focus();
                  textarea.select();
                  var successful = document.execCommand('copy');
                  document.body.removeChild(textarea);
                  if (successful) {
                      onSuccess();
                  } else {
                      onError(new Error('execCommand copy failed'));
                  }
              } catch (err) {
                  onError(err);
              }
          }
      } else {
          var formData = new FormData();
          formData.append('action', 'mdbb_get_header_services_json');
          formData.append('nonce', mdbb_ajax.nonce);

          fetch(mdbb_ajax.ajax_url, {
            method: 'POST',
            body: formData
          })
          .then(function(response) {
            if (!response.ok) {
                throw new Error('Network response was not ok: ' + response.statusText);
            }
            return response.text().then(function(text) {
                try {
                    return JSON.parse(text);
                } catch (e) {
                    console.error('Invalid JSON response:', text);
                    throw new Error('Invalid JSON response from server. Check console for details.');
                }
            });
          })
          .then(function(data) {
            if (data.success) {
              if (data.data && data.data.json) {
                  var textToCopy = data.data.json;
                  if (navigator.clipboard && navigator.clipboard.writeText) {
                      navigator.clipboard.writeText(textToCopy).then(onSuccess, onError);
                  } else {
                      try {
                          var textarea = document.createElement('textarea');
                          textarea.value = textToCopy;
                          textarea.style.position = 'fixed';
                          textarea.style.left = '-9999px';
                          textarea.style.top = '0';
                          document.body.appendChild(textarea);
                          textarea.focus();
                          textarea.select();
                          var successful = document.execCommand('copy');
                          document.body.removeChild(textarea);
                          if (successful) {
                              onSuccess();
                          } else {
                              onError(new Error('execCommand copy failed'));
                          }
                      } catch (err) {
                          onError(err);
                      }
                  }
              } else {
                  statusSpan.textContent = 'Error: Missing JSON data in response';
                  statusSpan.style.color = 'red';
              }
            } else {
              statusSpan.textContent = 'Error: ' + (data.data || 'Unknown error');
              statusSpan.style.color = 'red';
            }
          })
          .catch(function(err) {
            console.error(err);
            statusSpan.textContent = 'Error: ' + err.message;
            statusSpan.style.color = 'red';
          });
      }
    });
  }

  // Copy Header Grid JSON
  var copyJsonBtn = document.getElementById('mdbb_copy_header_grid_json');
  if (copyJsonBtn) {
    copyJsonBtn.addEventListener('click', function() {
      var statusSpan = document.getElementById('mdbb_copy_status');
      var hiddenTextarea = document.getElementById('mdbb_header_grid_json_val');
      var jsonText = hiddenTextarea ? hiddenTextarea.value : '';
      
      statusSpan.style.display = 'inline';
      statusSpan.textContent = 'Copying...';
      statusSpan.style.color = '#666';

      var onSuccess = function() {
          statusSpan.textContent = 'Copied to clipboard!';
          statusSpan.style.color = 'green';
          setTimeout(function() {
            statusSpan.style.display = 'none';
          }, 3000);
      };
      
      var onError = function(err) {
          console.error('Could not copy text: ', err);
          statusSpan.textContent = 'Failed to copy to clipboard: ' + err;
          statusSpan.style.color = 'red';
      };

      if (jsonText) {
          if (navigator.clipboard && navigator.clipboard.writeText) {
              navigator.clipboard.writeText(jsonText).then(onSuccess, onError);
          } else {
              try {
                  var textarea = document.createElement('textarea');
                  textarea.value = jsonText;
                  textarea.style.position = 'fixed';
                  textarea.style.left = '-9999px';
                  textarea.style.top = '0';
                  document.body.appendChild(textarea);
                  textarea.focus();
                  textarea.select();
                  var successful = document.execCommand('copy');
                  document.body.removeChild(textarea);
                  if (successful) {
                      onSuccess();
                  } else {
                      onError(new Error('execCommand copy failed'));
                  }
              } catch (err) {
                  onError(err);
              }
          }
      } else {
          var locations = document.getElementById('mdbb_locations').value;
          var formData = new FormData();
          formData.append('action', 'mdbb_get_header_grid_json');
          formData.append('nonce', mdbb_ajax.nonce);
          formData.append('locations', locations);

          fetch(mdbb_ajax.ajax_url, {
            method: 'POST',
            body: formData
          })
          .then(function(response) {
            if (!response.ok) {
                throw new Error('Network response was not ok: ' + response.statusText);
            }
            return response.text().then(function(text) {
                try {
                    return JSON.parse(text);
                } catch (e) {
                    console.error('Invalid JSON response:', text);
                    throw new Error('Invalid JSON response from server. Check console for details.');
                }
            });
          })
          .then(function(data) {
            if (data.success) {
              if (data.data && data.data.json) {
                  var textToCopy = data.data.json;
                  if (navigator.clipboard && navigator.clipboard.writeText) {
                      navigator.clipboard.writeText(textToCopy).then(onSuccess, onError);
                  } else {
                      try {
                          var textarea = document.createElement('textarea');
                          textarea.value = textToCopy;
                          textarea.style.position = 'fixed';
                          textarea.style.left = '-9999px';
                          textarea.style.top = '0';
                          document.body.appendChild(textarea);
                          textarea.focus();
                          textarea.select();
                          var successful = document.execCommand('copy');
                          document.body.removeChild(textarea);
                          if (successful) {
                              onSuccess();
                          } else {
                              onError(new Error('execCommand copy failed'));
                          }
                      } catch (err) {
                          onError(err);
                      }
                  }
              } else {
                  statusSpan.textContent = 'Error: Missing JSON data in response';
                  statusSpan.style.color = 'red';
              }
            } else {
              statusSpan.textContent = 'Error: ' + (data.data || 'Unknown error');
              statusSpan.style.color = 'red';
            }
          })
          .catch(function(err) {
            console.error(err);
            statusSpan.textContent = 'Error: ' + err.message;
            statusSpan.style.color = 'red';
          });
      }
    });
  }

  // Custom Nav Dropdown Generator with unmatched pages modal
  var generateCustomNavBtn = document.getElementById('mdbb_generate_custom_nav_dropdown');
  var unmatchedModal = document.getElementById('mdbb-unmatched-modal');
  var unmatchedList = document.getElementById('mdbb-unmatched-pages-list');
  var unmatchedConfirmBtn = document.getElementById('mdbb-unmatched-confirm-btn');
  var unmatchedDeclineBtn = document.getElementById('mdbb-unmatched-decline-btn');

  var pendingItems = null;
  var pendingBaseJson = null;
  var pendingSingleTextLinkTemplate = null;
  var pendingCustomNavTemplate = null;
  var pendingCodeBlockTemplate = null;
  var pendingStatusSpan = null;
  // Callback the unmatched-URL modal runs on confirm/decline, and a shared
  // resolver both the "Generate & Copy JSON" and "Update Sitemap" buttons use so
  // manually-entered URLs apply to BOTH actions.
  var pendingAction = null;
  var mdbbResolveUnmatched = null;

  if (generateCustomNavBtn && unmatchedModal && unmatchedList && unmatchedConfirmBtn && unmatchedDeclineBtn) {
    
    function findPageUrl(title) {
      if (!title) return null;
      var existingPages = mdbb_ajax.existing_pages || [];
      var cleanTitle = title.toString().replace(/\s+/g, ' ').trim().toLowerCase();
      var match = existingPages.find(function(p) {
        if (!p || !p.title) return false;
        var checkTitle = p.title.toString().replace(/\s+/g, ' ').trim().toLowerCase();
        return checkTitle === cleanTitle;
      });
      return match ? match.url : null;
    }

    function generateAndCopyJson(manualUrls) {
      if (!pendingItems || !pendingBaseJson || !pendingSingleTextLinkTemplate || !pendingCustomNavTemplate || !pendingCodeBlockTemplate || !pendingStatusSpan) {
        return;
      }
      
      var idCounter = 5000;
      var newChildren = [];

      pendingItems.forEach(function(item) {
        if (item.supportingPages.length > 0) {
          // Dropdown template
          var navDiv = JSON.parse(JSON.stringify(pendingCustomNavTemplate));
          navDiv.id = idCounter++;
          
          // Heading Box -> TextLink -> Service Title
          var headingBox = navDiv.children[0];
          var serviceLink = headingBox.children[0];
          serviceLink.id = idCounter++;
          serviceLink.data.properties.content.content.text = item.serviceTitle;
          
          var serviceUrl = findPageUrl(item.serviceTitle);
          if (serviceUrl) {
            serviceLink.data.properties.content.content.link.url = serviceUrl;
          } else if (manualUrls && manualUrls[item.serviceTitle]) {
            serviceLink.data.properties.content.content.link.url = manualUrls[item.serviceTitle];
          } else {
            serviceLink.data.properties.content.content.link.url = '#';
          }
          
          // Drop-down Content
          var dropdownContent = navDiv.children[1];
          var supportingTemplate = JSON.parse(JSON.stringify(dropdownContent.children[0]));
          
          dropdownContent.children = [];
          item.supportingPages.forEach(function(sp) {
            var spLink = JSON.parse(JSON.stringify(supportingTemplate));
            spLink.id = idCounter++;
            spLink.data.properties.content.content.text = sp;
            
            var spUrl = findPageUrl(sp);
            if (spUrl) {
              spLink.data.properties.content.content.link.url = spUrl;
            } else if (manualUrls && manualUrls[sp]) {
              spLink.data.properties.content.content.link.url = manualUrls[sp];
            } else {
              spLink.data.properties.content.content.link.url = '#';
            }
            dropdownContent.children.push(spLink);
          });
          
          newChildren.push(navDiv);
        } else {
          // Single TextLink template
          var singleLink = JSON.parse(JSON.stringify(pendingSingleTextLinkTemplate));
          singleLink.id = idCounter++;
          singleLink.data.properties.content.content.text = item.serviceTitle;
          
          var serviceUrl = findPageUrl(item.serviceTitle);
          if (serviceUrl) {
            singleLink.data.properties.content.content.link.url = serviceUrl;
          } else if (manualUrls && manualUrls[item.serviceTitle]) {
            singleLink.data.properties.content.content.link.url = manualUrls[item.serviceTitle];
          } else {
            singleLink.data.properties.content.content.link.url = '#';
          }
          
          newChildren.push(singleLink);
        }
      });

      // Clone and append CodeBlock at the end
      var finalCodeBlock = JSON.parse(JSON.stringify(pendingCodeBlockTemplate));
      finalCodeBlock.id = idCounter++;
      newChildren.push(finalCodeBlock);

      pendingBaseJson.element.children = newChildren;

      var finalJson = JSON.stringify(pendingBaseJson, null, 2);

      pendingStatusSpan.textContent = 'Copying...';
      pendingStatusSpan.style.color = '#666';

      var onSuccess = function() {
          pendingStatusSpan.textContent = 'Copied to clipboard!';
          pendingStatusSpan.style.color = 'green';
          setTimeout(function() {
            pendingStatusSpan.style.display = 'none';
          }, 3000);
      };
      
      var onError = function(err) {
          console.error('Could not copy text: ', err);
          pendingStatusSpan.textContent = 'Failed to copy to clipboard.';
          pendingStatusSpan.style.color = 'red';
      };

      if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(finalJson).then(onSuccess, onError);
      } else {
          try {
              var textarea = document.createElement('textarea');
              textarea.value = finalJson;
              textarea.style.position = 'fixed';
              textarea.style.left = '-9999px';
              textarea.style.top = '0';
              document.body.appendChild(textarea);
              textarea.focus();
              textarea.select();
              var successful = document.execCommand('copy');
              document.body.removeChild(textarea);
              if (successful) {
                  onSuccess();
              } else {
                  onError(new Error('execCommand copy failed'));
              }
          } catch (err) {
              onError(err);
          }
      }
    }

    // Shared: fetch latest pages, parse structure into items, find unmatched
    // titles, then run action(items, manualUrls) — directly if nothing is
    // unmatched, otherwise after the manual-URL modal is confirmed/declined.
    function resolveUnmatchedThen(structureText, statusSpan, action) {
      if (statusSpan) {
        statusSpan.style.display = 'inline';
        statusSpan.textContent = 'Fetching latest pages...';
        statusSpan.style.color = '#666';
      }

      var formData = new FormData();
      formData.append('action', 'mdbb_ajax_get_existing_pages');
      formData.append('nonce', mdbb_ajax.nonce);

      fetch(mdbb_ajax.ajax_url, { method: 'POST', body: formData })
      .then(function(res) { return res.json(); })
      .then(function(data) {
        if (data.success && data.data && data.data.existing_pages) {
          mdbb_ajax.existing_pages = data.data.existing_pages;
        }

        var items = [];
        var currentService = null;
        structureText.split('\n').forEach(function(line) {
          var t = line.trim();
          if (!t) return;
          if (t.charAt(0) === '>') {
            // Strip the leading ">" prefix (tolerate a legacy ">>").
            if (currentService) { currentService.supportingPages.push(t.replace(/^>+/, '').trim()); }
          } else {
            currentService = { serviceTitle: t, supportingPages: [] };
            items.push(currentService);
          }
        });

        var unmatchedPages = [];
        items.forEach(function(item) {
          if (!findPageUrl(item.serviceTitle)) { unmatchedPages.push(item.serviceTitle); }
          item.supportingPages.forEach(function(sp) {
            if (!findPageUrl(sp)) { unmatchedPages.push(sp); }
          });
        });

        if (unmatchedPages.length === 0) {
          action(items, null);
          return;
        }

        var uniqueUnmatched = [];
        unmatchedPages.forEach(function(page) {
          if (uniqueUnmatched.indexOf(page) === -1) { uniqueUnmatched.push(page); }
        });

        unmatchedList.innerHTML = '';
        uniqueUnmatched.forEach(function(page) {
          var row = document.createElement('div');
          row.className = 'mdbb-unmatched-row';
          var titleSpan = document.createElement('span');
          titleSpan.className = 'mdbb-unmatched-title';
          titleSpan.textContent = page;
          var urlInput = document.createElement('input');
          urlInput.type = 'text';
          urlInput.className = 'mdbb-unmatched-input';
          urlInput.placeholder = 'Enter URL or #';
          urlInput.setAttribute('data-page', page);
          row.appendChild(titleSpan);
          row.appendChild(urlInput);
          unmatchedList.appendChild(row);
        });

        pendingAction = function(manualUrls) { action(items, manualUrls); };
        unmatchedModal.style.display = 'flex';
      })
      .catch(function(err) {
        console.error('Error fetching page list:', err);
        if (statusSpan) {
          statusSpan.textContent = 'Failed to fetch page list.';
          statusSpan.style.color = 'red';
        }
      });
    }
    mdbbResolveUnmatched = resolveUnmatchedThen;

    generateCustomNavBtn.addEventListener('click', function() {
      var statusSpan = document.getElementById('mdbb_custom_nav_status');
      var structureText = document.getElementById('mdbb_services_supporting_menu_structure').value;
      var baseJsonStr = document.getElementById('mdbb_custom_nav_base_json').value;

      statusSpan.style.display = 'inline';
      if (!structureText.trim()) {
        statusSpan.textContent = 'Please enter menu structure.';
        statusSpan.style.color = 'red';
        return;
      }
      if (!baseJsonStr.trim()) {
        statusSpan.textContent = 'Template JSON not found.';
        statusSpan.style.color = 'red';
        return;
      }

      var baseJson;
      try {
        baseJson = JSON.parse(baseJsonStr);
      } catch (e) {
        statusSpan.textContent = 'Invalid Template JSON.';
        statusSpan.style.color = 'red';
        return;
      }

      var customNavTemplate = JSON.parse(JSON.stringify(baseJson.element.children[0]));
      var singleTextLinkTemplate = JSON.parse(JSON.stringify(baseJson.element.children[1]));
      var codeBlockTemplate = JSON.parse(JSON.stringify(baseJson.element.children[2]));

      resolveUnmatchedThen(structureText, statusSpan, function(items, manualUrls) {
        pendingItems = items;
        pendingBaseJson = baseJson;
        pendingSingleTextLinkTemplate = singleTextLinkTemplate;
        pendingCustomNavTemplate = customNavTemplate;
        pendingCodeBlockTemplate = codeBlockTemplate;
        pendingStatusSpan = statusSpan;
        generateAndCopyJson(manualUrls);
      });
    });

    // Modal action handlers -> dispatch to whichever action is pending
    // (Generate & Copy JSON, or Update Sitemap).
    unmatchedConfirmBtn.addEventListener('click', function() {
      var manualUrls = {};
      var inputs = unmatchedList.querySelectorAll('.mdbb-unmatched-input');
      inputs.forEach(function(input) {
        var page = input.getAttribute('data-page');
        var val = input.value.trim();
        if (val) {
          manualUrls[page] = val;
        }
      });
      unmatchedModal.style.display = 'none';
      var act = pendingAction || function(u) { generateAndCopyJson(u); };
      pendingAction = null;
      act(manualUrls);
    });

    unmatchedDeclineBtn.addEventListener('click', function() {
      unmatchedModal.style.display = 'none';
      var act = pendingAction || function(u) { generateAndCopyJson(u); };
      pendingAction = null;
      act(null);
    });
  }

  // Stage-2 navigation tools stay locked (non-expandable) until pages have
  // been generated — there is no sitemap / service URLs to work with before.
  var navToolsDetails = document.getElementById('mdbb_nav_tools');
  if (navToolsDetails && navToolsDetails.classList.contains('is-locked')) {
    var navToolsSummary = navToolsDetails.querySelector('summary');
    if (navToolsSummary) {
      navToolsSummary.addEventListener('click', function(e) { e.preventDefault(); });
    }
  }

  // Enable/disable the Custom Nav buttons based on the structure textarea,
  // and wire the "Update Sitemap" button to rebuild the Sitemap menu.
  var navStructureTextarea = document.getElementById('mdbb_services_supporting_menu_structure');
  var generateNavBtn = document.getElementById('mdbb_generate_custom_nav_dropdown');
  var updateSitemapBtn = document.getElementById('mdbb_update_sitemap_menu');

  if (navStructureTextarea) {
    var toggleNavButtons = function() {
      var empty = !navStructureTextarea.value.trim();
      if (generateNavBtn) { generateNavBtn.disabled = empty; }
      if (updateSitemapBtn) { updateSitemapBtn.disabled = empty; }
    };
    // Autosave the structure (debounced) so it survives page reloads.
    var navSaveTimer = null;
    var saveNavStructure = function() {
      var fd = new FormData();
      fd.append('action', 'mdbb_ajax_save_nav_structure');
      fd.append('nonce', mdbb_ajax.nonce);
      fd.append('structure', navStructureTextarea.value);
      fetch(mdbb_ajax.ajax_url, { method: 'POST', body: fd }).catch(function() {});
    };
    navStructureTextarea.addEventListener('input', function() {
      toggleNavButtons();
      clearTimeout(navSaveTimer);
      navSaveTimer = setTimeout(saveNavStructure, 800);
    });
    toggleNavButtons();
  }

  if (updateSitemapBtn && navStructureTextarea) {
    var sendSitemapUpdate = function(structureText, manualUrls, statusSpan) {
      updateSitemapBtn.disabled = true;
      if (statusSpan) {
        statusSpan.style.display = 'inline';
        statusSpan.textContent = 'Updating sitemap menu...';
        statusSpan.style.color = '#666';
      }

      var formData = new FormData();
      formData.append('action', 'mdbb_ajax_update_sitemap_menu');
      formData.append('nonce', mdbb_ajax.nonce);
      formData.append('structure', structureText);
      formData.append('manual_urls', JSON.stringify(manualUrls || {}));

      fetch(mdbb_ajax.ajax_url, { method: 'POST', body: formData })
        .then(function(res) { return res.json(); })
        .then(function(data) {
          updateSitemapBtn.disabled = false;
          if (!statusSpan) { return; }
          if (data && data.success) {
            var count = (data.data && data.data.count) ? data.data.count : 0;
            statusSpan.textContent = 'Sitemap menu updated (' + count + ' service items).';
            statusSpan.style.color = 'green';
            setTimeout(function() { statusSpan.style.display = 'none'; }, 4000);
          } else {
            statusSpan.textContent = (data && data.data) ? data.data : 'Update failed.';
            statusSpan.style.color = 'red';
          }
        })
        .catch(function(err) {
          console.error('Update sitemap failed:', err);
          updateSitemapBtn.disabled = false;
          if (statusSpan) {
            statusSpan.textContent = 'Request failed.';
            statusSpan.style.color = 'red';
          }
        });
    };

    updateSitemapBtn.addEventListener('click', function() {
      var statusSpan = document.getElementById('mdbb_update_sitemap_status');
      var structureText = navStructureTextarea.value;

      if (statusSpan) { statusSpan.style.display = 'inline'; }
      if (!structureText.trim()) {
        if (statusSpan) {
          statusSpan.textContent = 'Please enter menu structure.';
          statusSpan.style.color = 'red';
        }
        return;
      }

      // Reuse the same unmatched-URL modal so manually-entered URLs apply here
      // too (previously they only affected "Generate & Copy JSON").
      if (mdbbResolveUnmatched) {
        mdbbResolveUnmatched(structureText, statusSpan, function(items, manualUrls) {
          sendSitemapUpdate(structureText, manualUrls, statusSpan);
        });
      } else {
        sendSitemapUpdate(structureText, null, statusSpan);
      }
    });
  }

  // Media Uploader for Home CTA Background (image or video)
  var ctaBgBtn = document.getElementById('mdbb_home_cta_bg_select');
  var ctaBgInput = document.getElementById('mdbb_home_cta_bg_url');
  var ctaBgPreview = document.getElementById('mdbb_home_cta_bg_preview');
  var ctaBgPreviewVideo = document.getElementById('mdbb_home_cta_bg_preview_video');

  function ctaBgSelectedType() {
    var checked = document.querySelector('input[name="mdbb_home_cta_bg_type"]:checked');
    return checked && checked.value === 'video' ? 'video' : 'image';
  }

  function ctaBgRefreshPreview() {
    var type = ctaBgSelectedType();
    var url = ctaBgInput ? ctaBgInput.value.trim() : '';
    if (ctaBgPreview) {
      if (url && type === 'image') {
        // Hide instead of showing a broken-image icon when the URL is not an
        // image (e.g. a video URL left over after switching from Video).
        ctaBgPreview.onerror = function() {
          ctaBgPreview.style.display = 'none';
          ctaBgPreview.removeAttribute('src');
        };
        ctaBgPreview.src = url;
        ctaBgPreview.style.display = 'block';
      } else {
        ctaBgPreview.style.display = 'none';
        ctaBgPreview.removeAttribute('src');
      }
    }
    if (ctaBgPreviewVideo) {
      if (url && type === 'video') {
        ctaBgPreviewVideo.src = url;
        ctaBgPreviewVideo.style.display = 'block';
      } else {
        ctaBgPreviewVideo.style.display = 'none';
        ctaBgPreviewVideo.removeAttribute('src');
      }
    }
  }

  if (ctaBgBtn && ctaBgInput) {
    ctaBgBtn.addEventListener('click', function(e) {
      e.preventDefault();
      var type = ctaBgSelectedType();

      // Build a fresh frame each time so the library filter matches the current type.
      var ctaBgFrame = wp.media({
        title: type === 'video' ? 'Select Background Video' : 'Select Background Image',
        button: { text: type === 'video' ? 'Use this video' : 'Use this image' },
        library: { type: type },
        multiple: false
      });

      ctaBgFrame.on('select', function() {
        var attachment = ctaBgFrame.state().get('selection').first().toJSON();
        ctaBgInput.value = attachment.url;
        ctaBgRefreshPreview();
      });

      ctaBgFrame.open();
    });

    // Manual URL edits refresh the preview.
    ctaBgInput.addEventListener('change', ctaBgRefreshPreview);

    // Switching image/video updates button label + preview.
    var ctaBgTypeRadios = document.querySelectorAll('input[name="mdbb_home_cta_bg_type"]');
    ctaBgTypeRadios.forEach(function(radio) {
      radio.addEventListener('change', function() {
        ctaBgBtn.textContent = ctaBgSelectedType() === 'video' ? 'Select Video' : 'Select Image';
        ctaBgRefreshPreview();
      });
    });
    ctaBgBtn.textContent = ctaBgSelectedType() === 'video' ? 'Select Video' : 'Select Image';
    // Sync the preview to the current field value on load (e.g. after generating
    // pages the saved background reloads) so it isn't left blank.
    ctaBgRefreshPreview();
  }

  // ── Why Choose Icon Picker ──────────────────────────────────────────────
  var iconResults = document.getElementById('mdbb_icon_results');
  var iconSearchInput = document.getElementById('mdbb_icon_search');
  var iconSearchBtn = document.getElementById('mdbb_icon_search_btn');
  var iconSetFilter = document.getElementById('mdbb_icon_set_filter');
  var iconLoadMore = document.getElementById('mdbb_icon_load_more');
  var iconStatus = document.getElementById('mdbb_icon_status');
  var iconSlugField = document.getElementById('mdbb_why_choose_icon_slug');
  var iconSetField = document.getElementById('mdbb_why_choose_icon_set');
  var iconCurrent = document.getElementById('mdbb_icon_current');
  var iconCurrentPreview = document.getElementById('mdbb_icon_current_preview');
  var iconCurrentName = document.getElementById('mdbb_icon_current_name');
  var iconCurrentLabel = document.getElementById('mdbb_icon_current_label');
  var iconResetBtn = document.getElementById('mdbb_icon_reset');
  var iconCustomField = document.getElementById('mdbb_why_choose_icon_custom');
  var iconCustomTextarea = document.getElementById('mdbb_icon_custom_svg');
  var iconCustomApply = document.getElementById('mdbb_icon_custom_apply');
  var iconCustomFile = document.getElementById('mdbb_icon_custom_file');
  var iconBgText = document.getElementById('mdbb_why_choose_icon_bg');
  var iconBgPicker = document.getElementById('mdbb_why_choose_icon_bg_picker');
  var iconBgVar = document.getElementById('mdbb_icon_bg_var');
  var iconBgToggle = document.getElementById('mdbb_icon_bg_toggle');
  var iconBgControls = document.getElementById('mdbb_icon_bg_controls');
  var iconColorText = document.getElementById('mdbb_why_choose_icon_color');
  var iconColorPicker = document.getElementById('mdbb_why_choose_icon_color_picker');
  var iconColorVar = document.getElementById('mdbb_icon_color_var');
  var iconColorToggle = document.getElementById('mdbb_icon_color_toggle');
  var iconColorControls = document.getElementById('mdbb_icon_color_controls');

  if (iconResults && iconSlugField) {
    var iconOffset = 0;
    var iconLoading = false;

    // Source switcher (Default / From set / Custom) state.
    var iconSourceField = document.getElementById('mdbb_why_choose_icon_source');
    var iconSourceTabs = document.querySelectorAll('[data-icon-source]');
    var iconPanels = document.querySelectorAll('[data-icon-panel]');
    var setIconsLoaded = false;
    // Remember the last picked stock icon so flipping back to the Set tab restores
    // its preview; seed it from the server-rendered preview when Set is active.
    var lastSetSvg = (iconSourceField && iconSourceField.value === 'set' && iconCurrentPreview) ? iconCurrentPreview.innerHTML : '';
    var lastSetName = (iconSourceField && iconSourceField.value === 'set' && iconCurrentName) ? iconCurrentName.textContent : '';

    var setIconStatus = function(msg, color) {
      if (!iconStatus) { return; }
      if (!msg) { iconStatus.style.display = 'none'; return; }
      iconStatus.style.display = 'block';
      iconStatus.textContent = msg;
      iconStatus.style.color = color || '#64748b';
    };

    var clearCustomSvg = function() {
      if (iconCustomField) { iconCustomField.value = ''; }
      if (iconCustomTextarea) { iconCustomTextarea.value = ''; }
    };

    var selectIcon = function(icon, btn) {
      iconSlugField.value = icon.slug;
      iconSetField.value = icon.iconSetSlug;
      lastSetSvg = icon.svgCode;
      lastSetName = icon.name;
      if (iconSourceField) { iconSourceField.value = 'set'; }
      var cells = iconResults.querySelectorAll('.mdbb-icon-cell');
      cells.forEach(function(c) { c.classList.remove('is-selected'); });
      if (btn) { btn.classList.add('is-selected'); }
      if (iconCurrent) { iconCurrent.style.display = ''; }
      if (iconCurrentPreview) { iconCurrentPreview.innerHTML = icon.svgCode; }
      if (iconCurrentName) { iconCurrentName.textContent = icon.name; }
      if (iconCurrentLabel) { iconCurrentLabel.textContent = 'Selected:'; }
    };

    var renderIcons = function(icons, append) {
      if (!append) { iconResults.innerHTML = ''; }
      icons.forEach(function(icon) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'mdbb-icon-cell';
        btn.title = icon.name + ' (' + icon.iconSetSlug + ')';
        var sw = document.createElement('span');
        sw.className = 'mdbb-icon-cell__svg';
        sw.innerHTML = icon.svgCode;
        btn.appendChild(sw);
        if (iconSlugField.value === icon.slug && iconSetField.value === icon.iconSetSlug) {
          btn.classList.add('is-selected');
        }
        btn.addEventListener('click', function() { selectIcon(icon, btn); });
        iconResults.appendChild(btn);
      });
    };

    var loadIcons = function(append) {
      if (iconLoading) { return; }
      iconLoading = true;
      if (!append) { iconOffset = 0; }
      setIconStatus('Loading icons…');
      var fd = new FormData();
      fd.append('action', 'mdbb_ajax_search_icons');
      fd.append('nonce', mdbb_ajax.nonce);
      fd.append('search', iconSearchInput ? iconSearchInput.value : '');
      fd.append('set', iconSetFilter ? iconSetFilter.value : '');
      fd.append('offset', iconOffset);
      fetch(mdbb_ajax.ajax_url, { method: 'POST', body: fd })
        .then(function(r) { return r.json(); })
        .then(function(data) {
          iconLoading = false;
          if (!data.success) { setIconStatus((data && data.data) ? data.data : 'Failed to load icons.', 'red'); return; }
          var icons = (data.data && data.data.icons) ? data.data.icons : [];
          renderIcons(icons, append);
          iconOffset += icons.length;
          if (iconLoadMore) { iconLoadMore.style.display = (data.data && data.data.has_more) ? 'inline-block' : 'none'; }
          if (!append && icons.length === 0) { setIconStatus('No icons found. Try another set or search term.', '#64748b'); }
          else { setIconStatus(''); }
        })
        .catch(function() {
          iconLoading = false;
          setIconStatus('Request failed.', 'red');
        });
    };

    if (iconSearchBtn) { iconSearchBtn.addEventListener('click', function() { loadIcons(false); }); }
    if (iconSearchInput) {
      iconSearchInput.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') { e.preventDefault(); loadIcons(false); }
      });
    }
    if (iconSetFilter) { iconSetFilter.addEventListener('change', function() { loadIcons(false); }); }
    if (iconLoadMore) { iconLoadMore.addEventListener('click', function() { loadIcons(true); }); }

    // Load an uploaded .svg file's text into the textarea.
    if (iconCustomFile && iconCustomTextarea) {
      iconCustomFile.addEventListener('change', function() {
        var file = iconCustomFile.files && iconCustomFile.files[0];
        if (!file) { return; }
        var reader = new FileReader();
        reader.onload = function(e) { iconCustomTextarea.value = e.target.result; };
        reader.readAsText(file);
      });
    }

    // Apply pasted/uploaded SVG as the selected icon.
    if (iconCustomApply && iconCustomTextarea && iconCustomField) {
      iconCustomApply.addEventListener('click', function() {
        var svg = iconCustomTextarea.value.trim();
        if (svg.toLowerCase().indexOf('<svg') === -1) {
          setIconStatus('Please paste valid <svg> markup.', 'red');
          return;
        }
        setIconStatus('');
        iconCustomField.value = svg;
        if (iconSourceField) { iconSourceField.value = 'custom'; }
        if (iconCurrent) { iconCurrent.style.display = ''; }
        if (iconCurrentPreview) { iconCurrentPreview.innerHTML = svg; }
        if (iconCurrentName) { iconCurrentName.textContent = 'Custom icon'; }
        if (iconCurrentLabel) { iconCurrentLabel.textContent = 'Selected:'; }
      });
    }

    // ── Source tabs: reveal only the active source's panel, record the choice,
    // and refresh the preview to that source's current selection. ─────────────
    var updateIconPreviewForSource = function(source) {
      if (!iconCurrent) { return; }
      var defSvg = iconCurrent.getAttribute('data-default-svg') || '';
      var defName = iconCurrent.getAttribute('data-default-name') || '';
      var svg = defSvg, name = defName, label = 'Template default:';
      if (source === 'set' && iconSlugField.value && lastSetSvg) {
        svg = lastSetSvg; name = lastSetName; label = 'Selected:';
      } else if (source === 'custom' && iconCustomField && iconCustomField.value) {
        svg = iconCustomField.value; name = 'Custom icon'; label = 'Selected:';
      }
      if (iconCurrentPreview) { iconCurrentPreview.innerHTML = svg; }
      if (iconCurrentName) { iconCurrentName.textContent = name; }
      if (iconCurrentLabel) { iconCurrentLabel.textContent = label; }
    };
    var setIconSource = function(source) {
      if (iconSourceField) { iconSourceField.value = source; }
      iconSourceTabs.forEach(function(b) {
        var active = b.getAttribute('data-icon-source') === source;
        b.classList.toggle('is-active', active);
        b.setAttribute('aria-pressed', active ? 'true' : 'false');
      });
      iconPanels.forEach(function(p) {
        p.style.display = (p.getAttribute('data-icon-panel') === source) ? '' : 'none';
      });
      if (source === 'set' && !setIconsLoaded) { setIconsLoaded = true; loadIcons(false); }
      updateIconPreviewForSource(source);
    };
    iconSourceTabs.forEach(function(b) {
      b.addEventListener('click', function() { setIconSource(b.getAttribute('data-icon-source')); });
    });

    // Load the icon grid immediately only if the Set tab is the initial one
    // (otherwise it loads lazily the first time the user opens that tab).
    if (iconSourceField && iconSourceField.value === 'set') { setIconsLoaded = true; loadIcons(false); }
  }

  // Resolve a value that may be a design-system variable (var(--token) or a bare
  // --token) to a concrete #rrggbb using the map localized from PHP. Returns a
  // hex the native color picker can display, or '' when it can't be resolved
  // (unknown variable, or a non-hex value like a plain color name).
  var mdbbResolveVarColor = function(val) {
    if (!val) { return ''; }
    val = ('' + val).trim();
    var map = (window.mdbb_ajax && mdbb_ajax.color_vars) || {};
    var m = /^var\(\s*(--[a-z0-9_-]+)\s*\)$/i.exec(val) || /^(--[a-z0-9_-]+)$/i.exec(val);
    if (m) { return map[m[1].toLowerCase()] || ''; }
    return /^#([0-9a-f]{6})$/i.test(val) ? val.toLowerCase() : '';
  };

  // Replace the native datalist on a variable input with a custom dropdown:
  // the datalist hides all suggestions once the field holds an exact match, so
  // it can't be reopened to change the variable — and it can't show colors.
  // The custom list always opens on click and renders a color chip per option.
  var mdbbInitVarCombo = function(input) {
    if (!input) { return; }
    var datalist = document.getElementById('mdbb_color_vars_list');
    if (!datalist) { return; }
    var values = Array.prototype.map.call(datalist.querySelectorAll('option'), function(o) { return o.value; });
    if (!values.length) { return; }
    input.removeAttribute('list');
    // Keep the browser's own autofill/history popup from covering the custom list.
    input.setAttribute('autocomplete', 'off');
    input.setAttribute('spellcheck', 'false');

    var wrap = document.createElement('span');
    wrap.className = 'mdbb-var-combo';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);
    var list = document.createElement('div');
    list.className = 'mdbb-var-list';
    list.style.display = 'none';
    wrap.appendChild(list);
    var activeIdx = -1;

    var close = function() { list.style.display = 'none'; activeIdx = -1; };
    var pick = function(value) {
      input.value = value;
      close();
      // Reuse the existing input handler (fills the color text + preview).
      input.dispatchEvent(new Event('input', { bubbles: true }));
    };
    var render = function(filter) {
      list.innerHTML = '';
      var f = (filter || '').toLowerCase();
      var shown = 0;
      values.forEach(function(v) {
        if (f && v.toLowerCase().indexOf(f) === -1) { return; }
        var item = document.createElement('div');
        item.className = 'mdbb-var-item';
        var chip = document.createElement('span');
        chip.className = 'mdbb-var-chip';
        var hex = mdbbResolveVarColor(v);
        if (hex) { chip.style.background = hex; } else { chip.classList.add('is-unknown'); }
        chip.title = hex || 'Color not resolved';
        var label = document.createElement('span');
        label.className = 'mdbb-var-label';
        label.textContent = v;
        item.appendChild(chip);
        item.appendChild(label);
        // mousedown (not click) so it fires before the input's blur closes the list.
        item.addEventListener('mousedown', function(e) { e.preventDefault(); pick(v); });
        list.appendChild(item);
        shown++;
      });
      list.style.display = shown ? '' : 'none';
    };
    var openAll = function() { render(''); };

    // Always show the full list on click/focus — even with a value selected —
    // so the user can reopen it to switch variables without clearing the field.
    input.addEventListener('mousedown', openAll);
    input.addEventListener('focus', openAll);
    input.addEventListener('input', function() { render(input.value.trim()); activeIdx = -1; });
    input.addEventListener('blur', function() { setTimeout(close, 120); });
    input.addEventListener('keydown', function(e) {
      var items = list.querySelectorAll('.mdbb-var-item');
      if (e.key === 'Escape') { close(); return; }
      if (list.style.display === 'none' && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) { openAll(); return; }
      if (!items.length) { return; }
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        activeIdx = (e.key === 'ArrowDown')
          ? (activeIdx + 1) % items.length
          : (activeIdx <= 0 ? items.length - 1 : activeIdx - 1);
        items.forEach(function(it, i) { it.classList.toggle('is-active', i === activeIdx); });
        items[activeIdx].scrollIntoView({ block: 'nearest' });
      } else if (e.key === 'Enter' && activeIdx >= 0) {
        e.preventDefault();
        pick(items[activeIdx].querySelector('.mdbb-var-label').textContent);
      }
    });
  };
  mdbbInitVarCombo(iconBgVar);
  mdbbInitVarCombo(iconColorVar);

  // Why Choose icon background color: sync swatch <-> text, clear, live preview.
  if (iconBgText) {
    var iconCurrentPreviewEl = document.getElementById('mdbb_icon_current_preview');
    var applyBgPreview = function() {
      if (iconCurrentPreviewEl) {
        // Fall back to the template's default background (with concrete fallback)
        // when no custom background color is set, so the preview always shows it.
        var val = iconBgText.value.trim();
        if (!val && iconCurrent) { val = iconCurrent.getAttribute('data-default-bg') || ''; }
        // Resolve variables so both the preview and the color picker show the
        // real color; fall back to the raw value for plain colors.
        var resolved = mdbbResolveVarColor(val);
        iconCurrentPreviewEl.style.background = resolved || val;
        if (iconBgPicker && /^#([0-9a-f]{6})$/i.test(resolved)) { iconBgPicker.value = resolved; }
      }
    };
    if (iconBgPicker) {
      iconBgPicker.addEventListener('input', function() {
        iconBgText.value = iconBgPicker.value;
        // Picking a concrete color replaces any chosen design-system variable.
        if (iconBgVar) { iconBgVar.value = ''; }
        applyBgPreview();
      });
    }
    iconBgText.addEventListener('input', function() {
      if (iconBgPicker && /^#([0-9a-f]{6}|[0-9a-f]{3})$/i.test(iconBgText.value.trim())) {
        iconBgPicker.value = iconBgText.value.trim();
      }
      if (iconBgVar) { iconBgVar.value = ''; }
      applyBgPreview();
    });
    // Type any variable -> fill the field (full var(...) or a bare --token).
    if (iconBgVar) {
      iconBgVar.addEventListener('input', function() {
        var v = iconBgVar.value.trim();
        if (v === '') { return; }
        if (/^--[a-z0-9_-]+$/i.test(v)) { v = 'var(' + v + ')'; }
        iconBgText.value = v;
        applyBgPreview();
      });
    }
    // Optional toggle: unchecked = keep the template default (and resets choice).
    if (iconBgToggle) {
      iconBgToggle.addEventListener('change', function() {
        if (iconBgToggle.checked) {
          if (iconBgControls) { iconBgControls.style.display = ''; }
          if (iconBgText.value.trim() === '' && iconBgPicker) {
            iconBgText.value = iconBgPicker.value;
          }
        } else {
          if (iconBgControls) { iconBgControls.style.display = 'none'; }
          iconBgText.value = '';
          if (iconBgVar) { iconBgVar.value = ''; }
        }
        applyBgPreview();
      });
    }
    applyBgPreview();
  }

  // Why Choose icon (glyph) color: sync swatch <-> text, variable, optional toggle.
  if (iconColorText) {
    var iconPreviewSvgEl = document.getElementById('mdbb_icon_current_preview');
    var applyColorPreview = function() {
      if (iconPreviewSvgEl) {
        // Set the container colour (svg fill is currentColor) so it applies to the
        // default icon, any picked icon, and survives icon swaps. Fall back to the
        // template's default glyph colour when no custom colour is set.
        var val = iconColorText.value.trim();
        if (!val && iconCurrent) { val = iconCurrent.getAttribute('data-default-color') || ''; }
        // Resolve variables so the preview and the color picker show the real
        // color; fall back to the raw value for plain colors.
        var resolved = mdbbResolveVarColor(val);
        iconPreviewSvgEl.style.color = resolved || val;
        if (iconColorPicker && /^#([0-9a-f]{6})$/i.test(resolved)) { iconColorPicker.value = resolved; }
      }
    };
    if (iconColorPicker) {
      iconColorPicker.addEventListener('input', function() {
        iconColorText.value = iconColorPicker.value;
        // Picking a concrete color replaces any chosen design-system variable.
        if (iconColorVar) { iconColorVar.value = ''; }
        applyColorPreview();
      });
    }
    iconColorText.addEventListener('input', function() {
      if (iconColorPicker && /^#([0-9a-f]{6}|[0-9a-f]{3})$/i.test(iconColorText.value.trim())) {
        iconColorPicker.value = iconColorText.value.trim();
      }
      if (iconColorVar) { iconColorVar.value = ''; }
      applyColorPreview();
    });
    if (iconColorVar) {
      iconColorVar.addEventListener('input', function() {
        var v = iconColorVar.value.trim();
        if (v === '') { return; }
        if (/^--[a-z0-9_-]+$/i.test(v)) { v = 'var(' + v + ')'; }
        iconColorText.value = v;
        applyColorPreview();
      });
    }
    if (iconColorToggle) {
      iconColorToggle.addEventListener('change', function() {
        if (iconColorToggle.checked) {
          if (iconColorControls) { iconColorControls.style.display = ''; }
          if (iconColorText.value.trim() === '' && iconColorPicker) {
            iconColorText.value = iconColorPicker.value;
          }
        } else {
          if (iconColorControls) { iconColorControls.style.display = 'none'; }
          iconColorText.value = '';
          if (iconColorVar) { iconColorVar.value = ''; }
        }
        applyColorPreview();
      });
    }
    applyColorPreview();
  }

  refreshSelectAllState();
  toggleMarkdownFileState();



  // ── Form validation on submit ───────────────────────────────────────────
  var form = document.getElementById('mdbb-generator-form');
  if (form) {
    form.addEventListener('submit', function (e) {
      // Remember the current service-page order before the page reloads.
      mdbbSaveServiceOrder();

      var phoneInput = document.getElementById('mdbb_phone');
      var buttonTextInput = document.getElementById('mdbb_button_text');
      var isValid = true;
      var errors = [];

      if (phoneInput) {
        var phoneVal = phoneInput.value.trim();
        if (phoneVal === '') {
          isValid = false;
          phoneInput.style.borderColor = '#ef4444';
          phoneInput.style.boxShadow = '0 0 0 4px rgba(239, 68, 68, 0.1)';
          errors.push('Phone number is required.');
        } else if (!/^\d{3}-\d{3}-\d{4}$/.test(phoneVal)) {
          isValid = false;
          phoneInput.style.borderColor = '#ef4444';
          phoneInput.style.boxShadow = '0 0 0 4px rgba(239, 68, 68, 0.1)';
          errors.push('Phone number must be in XXX-XXX-XXXX format.');
        } else {
          phoneInput.style.borderColor = '';
          phoneInput.style.boxShadow = '';
        }
      }

      if (buttonTextInput) {
        var btnVal = buttonTextInput.value.trim();
        if (btnVal === '') {
          isValid = false;
          buttonTextInput.style.borderColor = '#ef4444';
          buttonTextInput.style.boxShadow = '0 0 0 4px rgba(239, 68, 68, 0.1)';
          errors.push('CTA Button Text is required.');
        } else {
          buttonTextInput.style.borderColor = '';
          buttonTextInput.style.boxShadow = '';
        }
      }

      if (!isValid) {
        e.preventDefault();
        e.stopImmediatePropagation();
        
        var existingNotice = document.querySelector('.mdbb-validation-notice');
        if (existingNotice) {
          existingNotice.remove();
        }

        var notice = document.createElement('div');
        notice.className = 'notice notice-error mdbb-validation-notice';
        notice.style.animation = 'fadeIn 0.3s ease-out';
        
        var message = document.createElement('p');
        message.innerHTML = '<strong>Validation Error:</strong> ' + errors.join(' ');
        notice.appendChild(message);

        form.insertBefore(notice, form.firstChild);
        notice.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
    });
  }
  
  // ── Hard Reset Click Confirmation ───────────────────────────────────────
  var hardResetForm = document.getElementById('mdbb_hard_reset_form');
  if (hardResetForm) {
    hardResetForm.addEventListener('submit', function (e) {
      var confirmed = confirm('⚠️ Are you absolutely sure you want to perform a Hard Reset?\n\nThis will clear all plugin configurations (Phone, CTA Background, Button text, Locations list, Service pages index) and permanently delete all log files under /logs/.\n\nThis action is irreversible!');
      if (!confirmed) {
        e.preventDefault();
      }
    });
  }

  // ── Clear All Logs AJAX Action ──────────────────────────────────────────
  var clearAllLogsBtn = document.getElementById('mdbb_clear_all_logs_btn');
  if (clearAllLogsBtn) {
    clearAllLogsBtn.addEventListener('click', function() {
      if (!confirm('⚠️ Are you sure you want to delete all generated log files? This cannot be undone!')) {
        return;
      }
      clearAllLogsBtn.textContent = 'Clearing...';
      clearAllLogsBtn.disabled = true;
      
      var formData = new FormData();
      formData.append('action', 'mdbb_ajax_clear_all_logs');
      formData.append('nonce', mdbb_ajax.nonce);
      
      fetch(mdbb_ajax.ajax_url, {
        method: 'POST',
        body: formData
      })
      .then(function(res) { return res.json(); })
      .then(function(data) {
        if (data.success) {
          // Hide logs table and show empty state message
          var table = document.getElementById('mdbb_logs_table');
          if (table) {
            table.style.display = 'none';
            var tbody = table.querySelector('tbody');
            if (tbody) {
              tbody.innerHTML = '';
            }
          }
          var noLogsMsg = document.getElementById('mdbb_no_logs_msg');
          if (noLogsMsg) {
            noLogsMsg.style.display = 'block';
          }
        } else {
          alert('Failed to clear logs: ' + (data.data || 'Unknown error'));
        }
      })
      .catch(function(err) {
        console.error(err);
        alert('Error clearing logs: ' + err.message);
      })
      .finally(function() {
        clearAllLogsBtn.textContent = 'Clear All Logs';
        clearAllLogsBtn.disabled = false;
      });
    });
  }

  // ── AJAX Logs view/copy/close actions ───────────────────────────────────
  
  // View JSON click
  document.querySelectorAll('.mdbb-view-json-btn').forEach(function(btn) {
    btn.addEventListener('click', function() {
      var row = btn.closest('tr');
      var basename = row.getAttribute('data-basename');
      var previewRow = document.querySelector('.mdbb-log-preview-row[data-basename="' + basename + '"]');
      
      if (!previewRow) return;
      
      if (previewRow.style.display !== 'none') {
        previewRow.style.display = 'none';
        btn.textContent = 'View JSON';
        return;
      }
      
      var pre = previewRow.querySelector('.mdbb-log-json-pre');
      if (pre.textContent === '') {
        pre.textContent = 'Loading log JSON...';
        btn.disabled = true;
        
        var formData = new FormData();
        formData.append('action', 'mdbb_ajax_get_log_json');
        formData.append('nonce', mdbb_ajax.nonce);
        formData.append('log_file', basename);
        
        fetch(mdbb_ajax.ajax_url, {
          method: 'POST',
          body: formData
        })
        .then(function(res) { return res.json(); })
        .then(function(data) {
          if (data.success && data.data && data.data.json) {
            pre.textContent = data.data.json;
          } else {
            pre.textContent = 'Error: ' + (data.data || 'Could not fetch JSON log details.');
          }
        })
        .catch(function(err) {
          pre.textContent = 'Error: ' + err.message;
        })
        .finally(function() {
          btn.disabled = false;
        });
      }
      
      previewRow.style.display = '';
      btn.textContent = 'Hide JSON';
    });
  });

  // Close Preview inside inline pre container
  document.querySelectorAll('.mdbb-close-preview-btn').forEach(function(closeBtn) {
    closeBtn.addEventListener('click', function() {
      var previewRow = closeBtn.closest('.mdbb-log-preview-row');
      var basename = previewRow.getAttribute('data-basename');
      var mainRow = document.querySelector('tr[data-basename="' + basename + '"]');
      
      if (previewRow) {
        previewRow.style.display = 'none';
      }
      if (mainRow) {
        var viewBtn = mainRow.querySelector('.mdbb-view-json-btn');
        if (viewBtn) {
          viewBtn.textContent = 'View JSON';
        }
      }
    });
  });

  // Copy JSON Helper
  document.querySelectorAll('.mdbb-copy-json-btn').forEach(function(btn) {
    btn.addEventListener('click', function() {
      var row = btn.closest('tr');
      var basename = row.getAttribute('data-basename');
      var previewRow = document.querySelector('.mdbb-log-preview-row[data-basename="' + basename + '"]');
      
      if (!previewRow) return;
      
      var pre = previewRow.querySelector('.mdbb-log-json-pre');
      
      var performCopy = function(textToCopy) {
        var originalText = btn.textContent;
        var onSuccess = function() {
          btn.textContent = 'Copied! ✅';
          btn.style.color = '#056f46';
          btn.style.fontWeight = 'bold';
          setTimeout(function() {
            btn.textContent = originalText;
            btn.style.color = '';
            btn.style.fontWeight = '';
          }, 2000);
        };
        
        var onError = function(err) {
          alert('Could not copy JSON to clipboard: ' + err);
        };

        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(textToCopy).then(onSuccess, onError);
        } else {
          try {
            var textarea = document.createElement('textarea');
            textarea.value = textToCopy;
            textarea.style.position = 'fixed';
            textarea.style.left = '-9999px';
            document.body.appendChild(textarea);
            textarea.focus();
            textarea.select();
            var successful = document.execCommand('copy');
            document.body.removeChild(textarea);
            if (successful) {
              onSuccess();
            } else {
              onError('Clipboard execution failed.');
            }
          } catch(err) {
            onError(err);
          }
        }
      };

      if (pre.textContent !== '' && pre.textContent !== 'Loading log JSON...' && !pre.textContent.startsWith('Error:')) {
        performCopy(pre.textContent);
      } else {
        // Fetch JSON first, then copy
        btn.disabled = true;
        var originalText = btn.textContent;
        btn.textContent = 'Fetching...';
        
        var formData = new FormData();
        formData.append('action', 'mdbb_ajax_get_log_json');
        formData.append('nonce', mdbb_ajax.nonce);
        formData.append('log_file', basename);
        
        fetch(mdbb_ajax.ajax_url, {
          method: 'POST',
          body: formData
        })
        .then(function(res) { return res.json(); })
        .then(function(data) {
          if (data.success && data.data && data.data.json) {
            pre.textContent = data.data.json;
            performCopy(data.data.json);
          } else {
            alert('Error fetching JSON: ' + (data.data || 'unknown error'));
          }
        })
        .catch(function(err) {
          alert('Error fetching JSON: ' + err.message);
        })
        .finally(function() {
          btn.disabled = false;
          btn.textContent = originalText;
        });
      }
    });
  });

  // Check Existing Pages before Form Submit
  var generatorForm = document.getElementById('mdbb-generator-form');
  var overwriteModal = document.getElementById('mdbb-overwrite-modal');
  var existingPagesList = document.getElementById('mdbb-existing-pages-list');
  var confirmBtn = document.getElementById('mdbb-modal-confirm-btn');
  var cancelBtn = document.getElementById('mdbb-modal-cancel-btn');
  var replacePagesInput = document.getElementById('mdbb_replace_pages_input');
  var bypassModal = false;

  if (generatorForm && overwriteModal && existingPagesList && confirmBtn && cancelBtn) {
    generatorForm.addEventListener('submit', function (e) {
      if (bypassModal) {
        return; // Proceed with submit
      }

      e.preventDefault();

      // Collect form data including files
      var formData = new FormData(generatorForm);
      formData.append('action', 'mdbb_check_existing_pages');
      formData.append('nonce', mdbb_ajax.nonce);

      // Disable generate button and show loading indicator
      var generateBtn = document.getElementById('mdbb_generate_pages_btn');
      var originalBtnVal = '';
      if (generateBtn) {
        originalBtnVal = generateBtn.value;
        generateBtn.value = 'Checking...';
        generateBtn.disabled = true;
      }

      fetch(mdbb_ajax.ajax_url, {
        method: 'POST',
        body: formData
      })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (data.success && data.data && data.data.existing && data.data.existing.length > 0) {
          // Populate list and show modal
          existingPagesList.innerHTML = '';
          data.data.existing.forEach(function (page) {
            var li = document.createElement('li');
            var link = document.createElement('a');
            link.href = page.url;
            link.target = '_blank';
            link.textContent = page.title + ' (' + page.slug + ')';
            li.appendChild(link);
            existingPagesList.appendChild(li);
          });
          overwriteModal.style.display = 'flex';
        } else {
          // No duplicates found, submit form normally
          bypassModal = true;
          if (replacePagesInput) {
            replacePagesInput.value = '';
          }
          generatorForm.submit();
        }
      })
      .catch(function (err) {
        alert('Error checking existing pages: ' + err.message);
        // Fallback: submit form anyway
        bypassModal = true;
        generatorForm.submit();
      })
      .finally(function () {
        if (generateBtn) {
          generateBtn.value = originalBtnVal;
          generateBtn.disabled = false;
        }
      });
    });

    confirmBtn.addEventListener('click', function () {
      bypassModal = true;
      if (replacePagesInput) {
        replacePagesInput.value = '1';
      }
      overwriteModal.style.display = 'none';
      generatorForm.submit();
    });

    cancelBtn.addEventListener('click', function () {
      overwriteModal.style.display = 'none';
    });
  }

  // ── Info Page Tabs Navigation & Copy-to-Clipboard Schema actions ─────────
  var infoTabs = document.querySelectorAll('.mdbb-info-tab-btn');
  infoTabs.forEach(function (tabBtn) {
    tabBtn.addEventListener('click', function () {
      infoTabs.forEach(function (btn) {
        btn.classList.remove('active');
        btn.style.background = 'transparent';
        btn.style.color = '#64748b';
      });
      tabBtn.classList.add('active');
      tabBtn.style.background = '#e2e8f0';
      tabBtn.style.color = '#1e293b';

      var tabContentId = 'mdbb-info-tab-content-' + tabBtn.getAttribute('data-tab');
      document.querySelectorAll('.mdbb-info-tab-content').forEach(function (content) {
        content.style.display = 'none';
      });
      var activeContent = document.getElementById(tabContentId);
      if (activeContent) {
        activeContent.style.display = 'block';
      }
    });
  });

  var schemaSubtabs = document.querySelectorAll('.mdbb-schema-subtab');
  schemaSubtabs.forEach(function (subtabBtn) {
    subtabBtn.addEventListener('click', function () {
      schemaSubtabs.forEach(function (btn) {
        btn.classList.remove('active');
        btn.style.background = 'transparent';
        btn.style.color = '#475569';
      });
      subtabBtn.classList.add('active');
      subtabBtn.style.background = '#ffffff';
      subtabBtn.style.color = '#0f172a';

      var subtabContentId = 'mdbb-schema-content-' + subtabBtn.getAttribute('data-subtab');
      document.querySelectorAll('.mdbb-schema-content-block').forEach(function (content) {
        content.style.display = 'none';
      });
      var activeContent = document.getElementById(subtabContentId);
      if (activeContent) {
        activeContent.style.display = 'block';
      }
    });
  });

  document.querySelectorAll('.mdbb-copy-schema-btn').forEach(function (copyBtn) {
    copyBtn.addEventListener('click', function () {
      var targetSelector = copyBtn.getAttribute('data-clipboard-target');
      var codeElem = document.querySelector(targetSelector);
      if (!codeElem) return;

      var textToCopy = codeElem.textContent;
      var originalText = copyBtn.textContent;

      var onSuccess = function () {
        copyBtn.textContent = 'Copied! ✅';
        copyBtn.style.background = '#10b981';
        copyBtn.style.color = '#ffffff';
        copyBtn.style.borderColor = '#10b981';
        setTimeout(function () {
          copyBtn.textContent = originalText;
          copyBtn.style.background = '#ffffff';
          copyBtn.style.color = '';
          copyBtn.style.borderColor = '';
        }, 2000);
      };

      var onError = function (err) {
        alert('Could not copy schema: ' + err);
      };

      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(textToCopy).then(onSuccess, onError);
      } else {
        try {
          var textarea = document.createElement('textarea');
          textarea.value = textToCopy;
          textarea.style.position = 'fixed';
          textarea.style.left = '-9999px';
          document.body.appendChild(textarea);
          textarea.focus();
          textarea.select();
          var successful = document.execCommand('copy');
          document.body.removeChild(textarea);
          if (successful) {
            onSuccess();
          } else {
            onError('execCommand fallback failed');
          }
        } catch (err) {
          onError(err);
        }
      }
    });
  });

  // ────────────────────────────────────────────────────────────────────────
});