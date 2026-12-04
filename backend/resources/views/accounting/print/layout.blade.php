<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') — Prompt Aid</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: Lato, "Segoe UI", Arial, sans-serif; color: #101012; margin: 0; background: #f4f2ee; font-size: 13px; }
        .sheet { max-width: 820px; margin: 24px auto; background: #fff; padding: 36px 40px; box-shadow: 0 2px 12px rgba(0,0,0,.08); }
        .sheet + .sheet { margin-top: 24px; }
        .head { display: flex; justify-content: space-between; gap: 24px; border-bottom: 3px solid #D0211C; padding-bottom: 16px; margin-bottom: 20px; }
        .brand { font-size: 22px; font-weight: 900; color: #D0211C; }
        .muted { color: #6E6A62; }
        h1 { font-size: 22px; margin: 0 0 4px; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; font-size: 11px; text-transform: uppercase; letter-spacing: .05em; color: #6E6A62; border-bottom: 1px solid #ddd; padding: 7px 6px; }
        td { padding: 7px 6px; border-bottom: 1px solid #eee; vertical-align: top; }
        .r { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .tot td { font-weight: 700; border-top: 2px solid #101012; border-bottom: none; }
        .grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-bottom: 20px; }
        .box { border: 1px solid #e5e2dc; border-radius: 8px; padding: 12px 14px; }
        .badge { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: 11px; font-weight: 700; text-transform: uppercase; }
        .foot { margin-top: 24px; font-size: 12px; color: #6E6A62; white-space: pre-line; }
        .bar { max-width: 820px; margin: 16px auto 0; text-align: right; }
        .bar button { background: #D0211C; color: #fff; border: 0; border-radius: 8px; padding: 9px 18px; font-weight: 700; cursor: pointer; }
        @media print {
            body { background: #fff; }
            .sheet { box-shadow: none; margin: 0; max-width: none; padding: 0; page-break-after: always; }
            .sheet:last-child { page-break-after: auto; }
            .bar { display: none; }
        }
    </style>
</head>
<body>
<div class="bar"><button type="button" onclick="window.print()">Print / save as PDF</button></div>
@yield('body')
</body>
</html>
