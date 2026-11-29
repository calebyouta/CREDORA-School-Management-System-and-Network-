# Generates Android launcher icons and splash images for one CREDORA app.
# Usage: icons.ps1 -Logo <png> -Res <android/app/src/main/res> -Badge <#hex> -Letter <P|T|C>
param([string]$Logo, [string]$Res, [string]$Badge, [string]$Letter)
$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Drawing
$logoImg = [System.Drawing.Image]::FromFile($Logo)
$badgeColor = [System.Drawing.ColorTranslator]::FromHtml($Badge)
$navy = [System.Drawing.ColorTranslator]::FromHtml('#050816')

function New-Canvas([int]$w, [int]$h) {
  $b = New-Object System.Drawing.Bitmap $w, $h, ([System.Drawing.Imaging.PixelFormat]::Format32bppArgb)
  $g = [System.Drawing.Graphics]::FromImage($b)
  $g.SmoothingMode = 'AntiAlias'; $g.InterpolationMode = 'HighQualityBicubic'; $g.PixelOffsetMode = 'HighQuality'; $g.TextRenderingHint = 'AntiAliasGridFit'
  return @($b, $g)
}
function Rounded([float]$x, [float]$y, [float]$w, [float]$h, [float]$r) {
  $p = New-Object System.Drawing.Drawing2D.GraphicsPath
  $p.AddArc($x, $y, 2*$r, 2*$r, 180, 90); $p.AddArc($x+$w-2*$r, $y, 2*$r, 2*$r, 270, 90)
  $p.AddArc($x+$w-2*$r, $y+$h-2*$r, 2*$r, 2*$r, 0, 90); $p.AddArc($x, $y+$h-2*$r, 2*$r, 2*$r, 90, 90); $p.CloseFigure(); return $p
}
# Logo centred in a box, plus the app's letter badge at the bottom-right of that box.
function Draw-Mark($g, [float]$cx, [float]$cy, [float]$box) {
  $g.DrawImage($logoImg, [float]($cx - $box/2), [float]($cy - $box/2 - $box*0.04), $box, $box)
  $d = $box * 0.38; $bx = $cx + $box*0.5 - $d*0.92; $by = $cy + $box*0.5 - $d*0.92
  $g.FillEllipse((New-Object System.Drawing.SolidBrush ([System.Drawing.Color]::White)), [float]($bx - $d*0.08), [float]($by - $d*0.08), [float]($d*1.16), [float]($d*1.16))
  $g.FillEllipse((New-Object System.Drawing.SolidBrush $badgeColor), $bx, $by, $d, $d)
  $f = New-Object System.Drawing.Font 'Arial', ([float]($d*0.52)), ([System.Drawing.FontStyle]::Bold), ([System.Drawing.GraphicsUnit]::Pixel)
  $sf = New-Object System.Drawing.StringFormat; $sf.Alignment = 'Center'; $sf.LineAlignment = 'Center'
  $g.DrawString($Letter, $f, [System.Drawing.Brushes]::White, (New-Object System.Drawing.RectangleF $bx, ([float]($by + $d*0.03)), $d, $d), $sf)
}
function Save($bmp, $path) { New-Item -ItemType Directory -Force (Split-Path $path) | Out-Null; $bmp.Save($path, [System.Drawing.Imaging.ImageFormat]::Png); $bmp.Dispose() }

$dens = @{ 'mdpi' = 1.0; 'hdpi' = 1.5; 'xhdpi' = 2.0; 'xxhdpi' = 3.0; 'xxxhdpi' = 4.0 }
foreach ($k in $dens.Keys) {
  $s = $dens[$k]
  # Legacy square icon (48dp): white rounded tile
  $n = [int](48*$s); $c = New-Canvas $n $n; $b = $c[0]; $g = $c[1]
  $g.FillPath([System.Drawing.Brushes]::White, (Rounded 0 0 $n $n ($n*0.22))); Draw-Mark $g ($n/2) ($n/2) ($n*0.78); $g.Dispose(); Save $b "$Res\mipmap-$k\ic_launcher.png"
  # Legacy round icon
  $c = New-Canvas $n $n; $b = $c[0]; $g = $c[1]
  $g.FillEllipse([System.Drawing.Brushes]::White, 0, 0, $n, $n); Draw-Mark $g ($n/2) ($n/2) ($n*0.7); $g.Dispose(); Save $b "$Res\mipmap-$k\ic_launcher_round.png"
  # Adaptive foreground (108dp canvas, keep inside the 66dp safe zone)
  $n = [int](108*$s); $c = New-Canvas $n $n; $b = $c[0]; $g = $c[1]
  Draw-Mark $g ($n/2) ($n/2) ($n*0.6); $g.Dispose(); Save $b "$Res\mipmap-$k\ic_launcher_foreground.png"
}
# Adaptive background colour
$bgXml = "$Res\values\ic_launcher_background.xml"
Set-Content -Encoding utf8 $bgXml '<?xml version="1.0" encoding="utf-8"?><resources><color name="ic_launcher_background">#FFFFFF</color></resources>'

# Splash images: replace every drawable*/splash.png the template ships, keeping each size.
Get-ChildItem $Res -Recurse -Filter splash.png | ForEach-Object {
  $old = [System.Drawing.Image]::FromFile($_.FullName); $w = $old.Width; $h = $old.Height; $old.Dispose()
  $c = New-Canvas $w $h; $b = $c[0]; $g = $c[1]
  $g.Clear($navy)
  $m = [Math]::Min($w, $h); $tile = $m * 0.26
  $glow = New-Object System.Drawing.Drawing2D.GraphicsPath; $glow.AddEllipse([float]($w/2 - $tile*1.6), [float]($h/2 - $tile*1.6), [float]($tile*3.2), [float]($tile*3.2))
  $pgb = New-Object System.Drawing.Drawing2D.PathGradientBrush $glow; $pgb.CenterColor = [System.Drawing.Color]::FromArgb(110, 47, 107, 255); $pgb.SurroundColors = @([System.Drawing.Color]::FromArgb(0, 5, 8, 22))
  $g.FillPath($pgb, $glow)
  $g.FillPath([System.Drawing.Brushes]::White, (Rounded ([float]($w/2 - $tile/2)) ([float]($h/2 - $tile/2)) $tile $tile ($tile*0.28)))
  $g.DrawImage($logoImg, [float]($w/2 - $tile*0.42), [float]($h/2 - $tile*0.42), [float]($tile*0.84), [float]($tile*0.84))
  $g.Dispose(); $b.Save($_.FullName, [System.Drawing.Imaging.ImageFormat]::Png); $b.Dispose()
}
$logoImg.Dispose()
"icons ok"
