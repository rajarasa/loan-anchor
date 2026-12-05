Add-Type -AssemblyName System.Drawing
$src = "C:\Users\rajar\.gemini\antigravity\brain\6c9b26d1-cc68-4e08-887b-c1d8bd2f8b58\.user_uploaded\media_1795590649996_9bccaedd.jpg"
$img = [System.Drawing.Image]::FromFile($src)
$rect = New-Object System.Drawing.Rectangle([int]($img.Width * 0.55), [int]($img.Height * 0.70), [int]($img.Width * 0.35), [int]($img.Height * 0.15))
$crop = New-Object System.Drawing.Bitmap($rect.Width, $rect.Height)
$g = [System.Drawing.Graphics]::FromImage($crop)
$g.DrawImage($img, (New-Object System.Drawing.Rectangle(0, 0, $rect.Width, $rect.Height)), $rect, [System.Drawing.GraphicsUnit]::Pixel)
$crop.Save("scratch\card_phones.png", [System.Drawing.Imaging.ImageFormat]::Png)
$g.Dispose()
$crop.Dispose()
$img.Dispose()
Write-Output "Successfully saved scratch\card_phones.png"
