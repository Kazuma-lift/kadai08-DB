document.documentElement.classList.add('js');

const firstInvalid = document.querySelector('.is-invalid');
if (firstInvalid) {
  firstInvalid.focus();
}

function refreshRowStatus(row) {
  if (!row || row.classList.contains('is-saved') || row.classList.contains('is-error')) {
    return;
  }
  const status = row.querySelector('.sheet-status');
  if (!status) {
    return;
  }
  let hasValue = false;
  for (const field of row.querySelectorAll('input, select, textarea')) {
    if (field.value !== '') {
      hasValue = true;
    }
  }
  status.textContent = hasValue ? '未保存' : '新規';
}

document.addEventListener('input', (event) => {
  refreshRowStatus(event.target.closest('tr'));
});
document.addEventListener('change', (event) => {
  refreshRowStatus(event.target.closest('tr'));
});

// 工事区分シートの行追加と、保存ボタンの二重送信防止
const workDivisionForm = document.querySelector('.work-division-form');
const workDivisionBody = document.querySelector('.work-division-body');
const newRowTemplate = document.querySelector('#new-row-template');
const addRowButton = document.querySelector('.add-row-button');
const saveButton = document.querySelector('.save-button');

if (workDivisionForm && workDivisionBody && newRowTemplate && addRowButton && saveButton) {
  // すでに表示されている未保存行の、次の番号
  let nextRowIndex = workDivisionBody.querySelectorAll('.is-new').length;

  addRowButton.addEventListener('click', () => {
    const newRow = newRowTemplate.content.firstElementChild.cloneNode(true);
    // ひな型の __INDEX__ を、この行の番号に置き換える（rows[0] のような名前になる）
    for (const element of newRow.querySelectorAll('[name]')) {
      element.name = element.name.replace('__INDEX__', String(nextRowIndex));
    }
    workDivisionBody.appendChild(newRow);
    nextRowIndex++;
    newRow.querySelector('select').focus();
  });

  // 送信中はボタンを止めて、連続クリックを防ぐ
  workDivisionForm.addEventListener('submit', () => {
    saveButton.disabled = true;
    saveButton.textContent = '保存中…';
  });

  // 戻るボタンでページが復元されたとき、ボタンを元に戻す
  window.addEventListener('pageshow', () => {
    saveButton.disabled = false;
    saveButton.textContent = '保存する';
  });
}

// 施設登録の二重送信防止
const facilityForm = document.querySelector('.facility-form');
const facilitySaveButton = document.querySelector('.facility-save-button');

if (facilityForm && facilitySaveButton) {
  facilityForm.addEventListener('submit', () => {
    facilitySaveButton.disabled = true;
    facilitySaveButton.textContent = '保存中…';
  });

  window.addEventListener('pageshow', () => {
    facilitySaveButton.disabled = false;
    facilitySaveButton.textContent = '施設を登録する';
  });
}

// 区画登録の行追加と、保存ボタンの二重送信防止
const unitForm = document.querySelector('.unit-form');
const unitBody = document.querySelector('.unit-body');
const newUnitTemplate = document.querySelector('#new-unit-template');
const addUnitButton = document.querySelector('.add-unit-button');
const unitSaveButton = document.querySelector('.unit-save-button');

if (unitForm && unitBody && newUnitTemplate && addUnitButton && unitSaveButton) {
  let nextUnitIndex = unitBody.querySelectorAll('.is-new').length;

  addUnitButton.addEventListener('click', () => {
    const newRow = newUnitTemplate.content.firstElementChild.cloneNode(true);
    for (const element of newRow.querySelectorAll('[name]')) {
      element.name = element.name.replace('__INDEX__', String(nextUnitIndex));
    }
    unitBody.appendChild(newRow);
    nextUnitIndex += 1;
    const firstInput = newRow.querySelector('input');
    if (firstInput) {
      firstInput.focus();
    }
  });

  unitForm.addEventListener('submit', () => {
    unitSaveButton.disabled = true;
    unitSaveButton.textContent = '保存中…';
  });

  window.addEventListener('pageshow', () => {
    unitSaveButton.disabled = false;
    unitSaveButton.textContent = '保存する';
  });
}

// 工事区分と設計指針書のタブ切り替え。リンク先はJavaScriptが無効でも開ける
const sheetTabs = document.querySelectorAll('.sheet-tab');
const sheetPanels = document.querySelectorAll('.sheet-panel');

if (sheetTabs.length > 0 && sheetPanels.length > 0) {
  for (const sheetTab of sheetTabs) {
    sheetTab.addEventListener('click', (event) => {
      event.preventDefault();
      const tabName = sheetTab.dataset.tab;
      for (const tab of sheetTabs) {
        const isCurrent = tab === sheetTab;
        tab.classList.toggle('is-current', isCurrent);
        if (isCurrent) {
          tab.setAttribute('aria-current', 'page');
        } else {
          tab.removeAttribute('aria-current');
        }
      }
      for (const panel of sheetPanels) {
        panel.hidden = panel.dataset.tab !== tabName;
      }
      // 再読み込みしても同じタブが開くよう、ページを移動せずにURLだけ書き換える
      history.replaceState(null, '', sheetTab.getAttribute('href'));
    });
  }
}

// 設計指針書の行追加と、保存ボタンの二重送信防止
const designRuleForm = document.querySelector('.design-rule-form');
const designRuleBody = document.querySelector('.design-rule-body');
const newDesignRuleTemplate = document.querySelector('#new-design-rule-template');
const addDesignRuleButton = document.querySelector('.add-design-rule-button');
const designRuleSaveButton = document.querySelector('.design-rule-save-button');

if (designRuleForm && designRuleBody && newDesignRuleTemplate && addDesignRuleButton && designRuleSaveButton) {
  let nextDesignRuleIndex = designRuleBody.querySelectorAll('.is-new').length;

  addDesignRuleButton.addEventListener('click', () => {
    const newRow = newDesignRuleTemplate.content.firstElementChild.cloneNode(true);
    for (const element of newRow.querySelectorAll('[name]')) {
      element.name = element.name.replace('__INDEX__', String(nextDesignRuleIndex));
    }
    designRuleBody.appendChild(newRow);
    nextDesignRuleIndex += 1;
    const firstInput = newRow.querySelector('input');
    if (firstInput) {
      firstInput.focus();
    }
  });

  designRuleForm.addEventListener('submit', () => {
    designRuleSaveButton.disabled = true;
    designRuleSaveButton.textContent = '保存中…';
  });

  window.addEventListener('pageshow', () => {
    designRuleSaveButton.disabled = false;
    designRuleSaveButton.textContent = '保存する';
  });
}

// 図面チェックの区画選択。選んだ時点で表示を切り替える（ボタンでも送れる）
const reviewSwitch = document.querySelector('.review-switch');
const reviewUnitSelect = document.querySelector('#unit-select');

if (reviewSwitch && reviewUnitSelect) {
  reviewUnitSelect.addEventListener('change', () => {
    if (reviewUnitSelect.value !== '') {
      reviewSwitch.requestSubmit();
    }
  });
}

// 左の項目を選ぶと、サーバーが書いた詳細を右ペインへ複製する
const reviewPicks = document.querySelectorAll('.review-pick');
const reviewDetailView = document.querySelector('.review-detail-view');

if (reviewPicks.length > 0 && reviewDetailView) {
  for (const reviewPick of reviewPicks) {
    reviewPick.addEventListener('click', () => {
      const source = reviewPick.parentElement.querySelector('.review-detail');
      if (!source) {
        return;
      }
      for (const pick of reviewPicks) {
        pick.classList.toggle('is-current', pick === reviewPick);
      }
      const copy = source.cloneNode(true);
      // 複製は hidden と id を引き継ぐ。右ペインでは表示し、id は重複させない
      copy.hidden = false;
      copy.removeAttribute('id');
      for (const element of copy.querySelectorAll('[id]')) {
        element.removeAttribute('id');
      }
      reviewDetailView.replaceChildren(copy);
    });
  }
}

// 資料読み込みは見た目だけ。ファイルは読まず、ブラウザが開かないようにする
const documentsDrop = document.querySelector('.documents-drop');
const documentsDropStatus = document.querySelector('.documents-drop-status');

if (documentsDrop && documentsDropStatus) {
  window.addEventListener('dragover', (event) => {
    event.preventDefault();
  });
  window.addEventListener('drop', (event) => {
    event.preventDefault();
  });

  documentsDrop.addEventListener('dragover', (event) => {
    event.preventDefault();
    documentsDrop.classList.add('is-dragover');
  });
  documentsDrop.addEventListener('dragleave', () => {
    documentsDrop.classList.remove('is-dragover');
  });
  documentsDrop.addEventListener('drop', (event) => {
    event.preventDefault();
    documentsDrop.classList.remove('is-dragover');
    documentsDropStatus.textContent = '取り込みは未実装です。ファイルは読み込んでいません。';
  });
}
