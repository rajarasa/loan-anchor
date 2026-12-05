$files = @(
  "about.html",
  "contact.html",
  "index.html",
  "privacy-policy.html",
  "services.html",
  "terms.html",
  "components/footer.html"
)

$targetDesktop = @"
            U.A.E Dubai, PO BOX 22169<br>
            Office 603, Mai Tower, Al Nahda 1
"@

$replaceDesktop = @"
            <a href="https://maps.google.com/?q=Mai+Tower,+Al+Nahda+1,+Dubai" target="_blank" rel="noopener noreferrer" class="font-bold text-navy hover:text-gold transition-colors inline-block mb-1">Loan Anchor Financing Brokers LLC</a><br>
            U.A.E Dubai, PO BOX 22169<br>
            Office 603, Mai Tower, Al Nahda 1
"@

$targetMobile = @"
          U.A.E Dubai, PO BOX 22169<br>
          Office 603, Mai Tower, Al Nahda 1
"@

$replaceMobile = @"
          <a href="https://maps.google.com/?q=Mai+Tower,+Al+Nahda+1,+Dubai" target="_blank" rel="noopener noreferrer" class="font-bold text-navy hover:text-gold transition-colors inline-block mb-1">Loan Anchor Financing Brokers LLC</a><br>
          U.A.E Dubai, PO BOX 22169<br>
          Office 603, Mai Tower, Al Nahda 1
"@

$targetCompact = @"
        U.A.E Dubai, PO BOX 22169<br>
        Office 603, Mai Tower, Al Nahda 1
"@

$replaceCompact = @"
        <a href="https://maps.google.com/?q=Mai+Tower,+Al+Nahda+1,+Dubai" target="_blank" rel="noopener noreferrer" class="font-bold text-navy hover:text-gold transition-colors inline-block mb-1">Loan Anchor Financing Brokers LLC</a><br>
        U.A.E Dubai, PO BOX 22169<br>
        Office 603, Mai Tower, Al Nahda 1
"@

foreach ($f in $files) {
  $path = Resolve-Path $f
  $content = [System.IO.File]::ReadAllText($path, [System.Text.Encoding]::UTF8)
  
  if ($content.Contains($targetDesktop)) {
    $content = $content.Replace($targetDesktop, $replaceDesktop)
  }
  if ($content.Contains($targetMobile)) {
    $content = $content.Replace($targetMobile, $replaceMobile)
  }
  if ($content.Contains($targetCompact)) {
    $content = $content.Replace($targetCompact, $replaceCompact)
  }
  
  [System.IO.File]::WriteAllText($path, $content, [System.Text.Encoding]::UTF8)
  Write-Output "Processed footer in $f"
}
