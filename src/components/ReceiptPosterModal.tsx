'use client';

import React, { useEffect, useRef, useState } from 'react';
import { X, Download, Printer, ShieldCheck, CheckCircle2 } from 'lucide-react';

export interface ReceiptPosterData {
  receiptNumber: string;
  donorName: string;
  donorAddress?: string | null;
  amountInr: number;
  dateIst: string;
  monthsLabel: string;
  planLabel?: string;
  collectorLabel?: string;
  method: string;
  verificationToken?: string | null;
}

export default function ReceiptPosterModal({
  receipt,
  onClose,
}: {
  receipt: ReceiptPosterData | null;
  onClose: () => void;
}) {
  const canvasRef = useRef<HTMLCanvasElement | null>(null);
  const [posterUrl, setPosterUrl] = useState<string>('');
  const [rendering, setRendering] = useState(false);

  useEffect(() => {
    if (!receipt) return;
    let cancelled = false;
    setRendering(true);

    const img = new Image();
    img.crossOrigin = 'anonymous';
    img.src = '/uploads/receipt_template.jpg';
    img.onload = () => {
      if (cancelled) return;
      const canvas = canvasRef.current;
      if (!canvas) return;
      const ctx = canvas.getContext('2d');
      if (!ctx) return;

      canvas.width = 1080;
      canvas.height = 1350;
      ctx.drawImage(img, 0, 0, 1080, 1350);

      // 1. Receipt No & Date (exact calibrated coordinates)
      ctx.fillStyle = '#0f3b7d';
      ctx.textAlign = 'left';
      ctx.textBaseline = 'alphabetic';
      ctx.font = 'bold 25px sans-serif';
      ctx.fillText(receipt.receiptNumber, 325, 430);
      ctx.font = '600 25px sans-serif';
      ctx.fillText(receipt.dateIst, 225, 484);

      // 2. Donor Name & Address
      ctx.textAlign = 'center';
      ctx.fillStyle = '#0f172a';
      ctx.font = 'bold 40px sans-serif';
      ctx.fillText(receipt.donorName || 'Valued Donor', 540, 622);

      if (receipt.donorAddress) {
        ctx.fillStyle = '#475569';
        ctx.font = '500 24px sans-serif';
        ctx.fillText(receipt.donorAddress, 540, 672);
      }

      // 3. Amount inside blue capsule
      ctx.fillStyle = '#ffffff';
      ctx.textBaseline = 'middle';
      ctx.font = 'bold 48px sans-serif';
      ctx.fillText(`₹ ${receipt.amountInr.toLocaleString('en-IN')}.00`, 542, 821);

      // 4. Collector line
      ctx.textBaseline = 'alphabetic';
      ctx.fillStyle = '#0f3b7d';
      ctx.font = 'bold 20px sans-serif';
      ctx.fillText(
        receipt.collectorLabel || `Collected via ${receipt.method} • Ihyaussunna Union`,
        540,
        960
      );

      // 5. Months badge pills
      const months = receipt.monthsLabel
        .split(',')
        .map((m) => m.trim())
        .filter(Boolean);
      const pillList = ['Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec', 'Jan', 'Feb', 'Mar'];
      const pillW = 62;
      const pillH = 30;
      const gap = 8;
      const totalW = 5 * pillW + 4 * gap;
      const startX = 250 - totalW / 2;

      pillList.forEach((m, idx) => {
        const col = idx % 5;
        const row = Math.floor(idx / 5);
        const px = startX + col * (pillW + gap);
        const py = 1058 - pillH - 4 + row * (pillH + gap);
        const isPaid = months.some((sel) => sel.toLowerCase().startsWith(m.toLowerCase()));

        ctx.beginPath();
        ctx.roundRect(px, py, pillW, pillH, 10);
        ctx.fillStyle = isPaid ? '#10b981' : '#e2f5ea';
        ctx.fill();

        ctx.fillStyle = isPaid ? '#ffffff' : '#065f46';
        ctx.font = 'bold 14px sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(m, px + pillW / 2, py + pillH / 2);
      });

      // 6. Plan capsule
      const planText = receipt.planLabel || 'AL MAHABAH Fund';
      ctx.font = 'bold 18px sans-serif';
      const pWidth = Math.max(195, ctx.measureText(planText).width + 44);
      ctx.beginPath();
      ctx.roundRect(830 - pWidth / 2, 1058 - 22, pWidth, 44, 22);
      ctx.fillStyle = '#0ea5e9';
      ctx.fill();
      ctx.fillStyle = '#ffffff';
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      ctx.fillText(planText, 830, 1058);

      setPosterUrl(canvas.toDataURL('image/jpeg', 0.94));
      setRendering(false);
    };
    img.onerror = () => {
      if (!cancelled) setRendering(false);
    };

    return () => {
      cancelled = true;
    };
  }, [receipt]);

  if (!receipt) return null;

  const handleDownload = () => {
    if (!posterUrl) return;
    const link = document.createElement('a');
    link.download = `${receipt.receiptNumber}.jpg`;
    link.href = posterUrl;
    link.click();
  };

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/70 p-4 backdrop-blur-sm">
      <div className="max-h-[92vh] w-full max-w-xl overflow-y-auto rounded-3xl bg-white p-6 shadow-2xl dark:bg-slate-900">
        <div className="no-print mb-4 flex items-center justify-between border-b border-slate-100 pb-3 dark:border-slate-800">
          <div className="flex items-center gap-2">
            <CheckCircle2 className="h-5 w-5 text-emerald-600" />
            <div>
              <h3 className="text-sm font-bold text-slate-900 dark:text-white">
                Official Digital Receipt • {receipt.receiptNumber}
              </h3>
              <p className="text-xs text-slate-500">Ihyaussunna Markaz Students&apos; Union</p>
            </div>
          </div>
          <button
            onClick={onClose}
            className="rounded-full p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
          >
            <X className="h-4 w-4" />
          </button>
        </div>

        <canvas ref={canvasRef} className="hidden" />

        {rendering ? (
          <div className="flex h-72 items-center justify-center rounded-2xl bg-slate-100 text-xs text-slate-500">
            Rendering official 1080x1350 receipt poster...
          </div>
        ) : posterUrl ? (
          <div className="overflow-hidden rounded-2xl border border-slate-200 shadow-inner">
            <img src={posterUrl} alt={`Receipt ${receipt.receiptNumber}`} className="mx-auto w-full max-w-sm" />
          </div>
        ) : (
          <div className="rounded-2xl border border-slate-200 bg-slate-50 p-5 text-sm">
            <p className="font-bold text-[#0B4C8C]">AL MAHABAH – Official Receipt</p>
            <p>Receipt No: {receipt.receiptNumber}</p>
            <p>Donor: {receipt.donorName}</p>
            <p>Amount: ₹{receipt.amountInr.toFixed(2)}</p>
            <p>Date (IST): {receipt.dateIst}</p>
            <p>Allocation: {receipt.monthsLabel}</p>
          </div>
        )}

        {receipt.verificationToken && (
          <div className="mt-3 flex items-center justify-between rounded-xl bg-blue-50 px-3.5 py-2 text-xs text-[#0B4C8C] dark:bg-blue-950/40 dark:text-blue-200">
            <span className="flex items-center gap-1.5 font-medium">
              <ShieldCheck className="h-4 w-4" /> Public Verification Token
            </span>
            <a
              href={`/verify?token=${receipt.verificationToken}`}
              className="font-mono font-bold underline"
            >
              Verify Online
            </a>
          </div>
        )}

        <div className="no-print mt-4 grid grid-cols-2 gap-3">
          <button
            onClick={handleDownload}
            disabled={!posterUrl}
            className="flex items-center justify-center gap-2 rounded-xl bg-[#0B4C8C] px-4 py-2.5 text-xs font-bold text-white hover:bg-[#166EB4] disabled:opacity-50"
          >
            <Download className="h-4 w-4" /> Download JPG
          </button>
          <button
            onClick={() => window.print()}
            className="flex items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-bold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
          >
            <Printer className="h-4 w-4" /> Print Voucher
          </button>
        </div>
      </div>
    </div>
  );
}
