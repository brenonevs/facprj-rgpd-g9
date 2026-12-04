document.querySelector('#application-form')?.addEventListener('submit', event => {
  const file = document.querySelector('#cv')?.files?.[0];
  const cv = document.querySelector('#cv');
  cv.setCustomValidity('');
  if (file && (file.size > 5 * 1024 * 1024 || !file.name.toLowerCase().endsWith('.pdf'))) {
    cv.setCustomValidity('Select a PDF file up to 5 MB.');
    cv.reportValidity();
    event.preventDefault();
  }
});
