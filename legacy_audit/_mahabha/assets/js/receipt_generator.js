function normalizeWhatsAppNumber(number) {
    const digits = String(number || '').replace(/\D/g, '');
    if (!digits) return '';
    if (digits.length === 10) return '91' + digits;
    if (digits.length === 11 && digits.startsWith('0')) return '91' + digits.slice(1);
    return digits;
}

if (!CanvasRenderingContext2D.prototype.roundRect) {
    CanvasRenderingContext2D.prototype.roundRect = function (x, y, w, h, r) {
        if (w < 2 * r) r = w / 2;
        if (h < 2 * r) r = h / 2;
        this.moveTo(x + r, y);
        this.arcTo(x + w, y, x + w, y + h, r);
        this.arcTo(x + w, y + h, x, y + h, r);
        this.arcTo(x, y + h, x, y, r);
        this.arcTo(x, y, x + r, y, r);
        return this;
    };
}

function openWhatsApp(number, message) {
    const phone = normalizeWhatsAppNumber(number);
    const baseUrl = phone ? `https://wa.me/${phone}` : 'https://wa.me/';
    window.open(`${baseUrl}?text=${encodeURIComponent(message)}`, '_blank', 'noopener');
}

const _receiptImageCache = {};

function loadImage(src) {
    if (_receiptImageCache[src] && _receiptImageCache[src].complete && _receiptImageCache[src].naturalWidth > 0) {
        return Promise.resolve(_receiptImageCache[src]);
    }
    return new Promise((resolve, reject) => {
        const image = new Image();
        image.crossOrigin = "anonymous";
        
        const timeout = setTimeout(() => {
            reject(new Error("Image load timed out"));
        }, 5000);

        image.onload = () => {
            clearTimeout(timeout);
            _receiptImageCache[src] = image;
            resolve(image);
        };
        image.onerror = (e) => {
            clearTimeout(timeout);
            reject(new Error("Image failed to load: " + src));
        };
        image.src = src;
    });
}

function drawReceiptText(ctx, field, text) {
    const setting = typeof receiptTextSettings !== 'undefined' ? receiptTextSettings[field] || {} : {};
    const x = Number(setting.x_pos || 0);
    const y = Number(setting.y_pos || 0);
    const size = Number(setting.font_size || 32);
    let weight = setting.font_weight || (field === 'amount' ? '700' : '500');
    let family = setting.font_family || 'Poppins';

    // Force Malayalam fonts for name and address as requested
    if (field === 'donor_name') {
        family = 'FKL-Dhikk-Bold';
        weight = 'normal';
    } else if (field === 'address') {
        family = 'FKL-Dhikk-SemiBold';
        weight = 'normal';
    }

    ctx.font = `${weight} ${size}px "${family}", Arial, sans-serif`;
    ctx.fillStyle = setting.color || (field === 'amount' ? '#15803d' : '#1f2937');
    ctx.textAlign = setting.align || 'left';
    ctx.textBaseline = 'top';
    ctx.fillText(String(text || ''), x, y);
}

function drawReceiptButton(ctx, field, text) {
    const setting = typeof receiptTextSettings !== 'undefined' ? receiptTextSettings[field] || {} : {};
    const x = Number(setting.x_pos || 0);
    const y = Number(setting.y_pos || 0);
    const size = Number(setting.font_size || 30);
    let weight = setting.font_weight || '500';
    let family = setting.font_family || 'Poppins';
    let bgColor = setting.color || '#014dab';
    
    ctx.font = `${weight} ${size}px "${family}", Arial, sans-serif`;
    
    const textStr = String(text || '');
    const textWidth = ctx.measureText(textStr).width;
    const paddingX = 20;
    const paddingY = 15;
    const buttonWidth = textWidth + paddingX * 2;
    const buttonHeight = size + paddingY * 2;
    
    ctx.fillStyle = bgColor;
    ctx.beginPath();
    ctx.roundRect(x, y, buttonWidth, buttonHeight, buttonHeight / 2);
    ctx.fill();
    
    ctx.fillStyle = '#ffffff';
    ctx.textAlign = 'left';
    ctx.textBaseline = 'top';
    ctx.fillText(textStr, x + paddingX, y + paddingY);
}

function drawMonthsGrid(ctx, field, textString) {
    const setting = typeof receiptTextSettings !== 'undefined' ? receiptTextSettings[field] || {} : {};
    const startX = Number(setting.x_pos || 200);
    const startY = Number(setting.y_pos || 1035);
    const size = Number(setting.font_size || 20);
    let weight = setting.font_weight || '400';
    let family = setting.font_family || 'Poppins';
    let color = setting.color || '#00d400';
    
    ctx.font = `${weight} ${size}px "${family}", Arial, sans-serif`;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'top';

    const allMonths = ["Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec", "Jan", "Feb", "Mar"];
    const fullNames = ["june", "july", "august", "september", "october", "november", "december", "january", "february", "march"];
    const selStr = String(textString || '').toLowerCase();
    
    let currentX = startX;
    let currentY = startY;
    
    const paddingY = size * 0.4;
    const btnWidth = size * 3;
    const btnHeight = size + paddingY * 2;
    const gapX = btnWidth + size * 0.5;
    const gapY = btnHeight + size * 0.5;
    
    allMonths.forEach((abbr, index) => {
        if (index === 5) { 
            currentX = startX;
            currentY += gapY;
        }
        
        let isSelected = false;
        if (selStr.includes(abbr.toLowerCase()) || selStr.includes(fullNames[index])) {
            isSelected = true;
        }
        if (selStr.includes('10 months') && index < 10) {
            isSelected = true;
        }

        // Draw Button Background
        ctx.beginPath();
        ctx.roundRect(currentX - btnWidth/2, currentY - paddingY, btnWidth, btnHeight, btnHeight / 2);
        
        if (isSelected) {
            // Selected: Solid color background, white text
            ctx.globalAlpha = 1.0;
            ctx.fillStyle = color;
            ctx.fill();
            ctx.fillStyle = '#ffffff';
        } else {
            // Unselected: Light color background, colored text
            ctx.globalAlpha = 0.15;
            ctx.fillStyle = color;
            ctx.fill();
            ctx.globalAlpha = 1.0;
            ctx.fillStyle = color;
        }
        
        // Draw text
        ctx.fillText(abbr, currentX, currentY);
        currentX += gapX;
    });
    ctx.globalAlpha = 1.0;
}

function receiptCampaignerDetails(data) {
    const name = data.receiver_name || (typeof receiverName !== 'undefined' ? receiverName : '');
    const className = data.receiver_class || (typeof receiverClass !== 'undefined' ? receiverClass : '');
    const reg = data.receiver_reg || (typeof receiverReg !== 'undefined' ? receiverReg : '');
    return `Collected by: ${name}${className ? ' | Class ' + className : ''}${reg ? ' | ID ' + reg : ''}`;
}

async function generateReceiptCanvas(data) {
    if (!data || !data.receipt_no) {
        throw new Error('Receipt details are not ready.');
    }

    const template = await loadImage(receiptTemplateUrl);
    const canvas = document.createElement('canvas');
    canvas.width = 1080;
    canvas.height = 1350;
    const ctx = canvas.getContext('2d');
    ctx.drawImage(template, 0, 0, 1080, 1350);
    
    if (document.fonts && document.fonts.ready) {
        // Wrap in timeout in case fonts hang the promise (Chromium bug)
        await Promise.race([
            document.fonts.ready,
            new Promise(r => setTimeout(r, 1000))
        ]);
    }

    drawReceiptText(ctx, 'receipt_no', data.receipt_no);
    drawReceiptText(ctx, 'date', data.donation_date);
    drawReceiptText(ctx, 'donor_name', data.donor_name);
    drawReceiptText(ctx, 'address', data.donor_address || 'N/A');
    drawReceiptText(ctx, 'amount', `\u20B9 ${parseFloat(data.amount || 0)}`);
    drawReceiptText(ctx, 'receiver_name', receiptCampaignerDetails(data));
    
    if (data.month_plan) {
        drawReceiptButton(ctx, 'plan', `Plan: ${data.month_plan}`);
    }
    
    if (data.donation_month_full || data.donation_month) {
        drawMonthsGrid(ctx, 'months_grid', data.donation_month_full || data.donation_month);
    }
    
    if (data.status === 'Pending') {
        ctx.font = 'bold 35px "Poppins", sans-serif';
        ctx.fillStyle = '#ef4444'; // Red
        ctx.textAlign = 'left';
        ctx.textBaseline = 'top';
        ctx.fillText('Amount Pending', 710, 440);
    }

    return canvas;
}

async function generateReceiptImage(data) {
    const canvas = await generateReceiptCanvas(data);
    return canvas.toDataURL('image/jpeg', 0.95);
}

async function receiptBlob(data) {
    const canvas = await generateReceiptCanvas(data);
    return new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.95));
}

async function shareReceiptPoster(data) {
    try {
        const whatsappNumber = data.donor_whatsapp || data.donor_phone;
        if (!normalizeWhatsAppNumber(whatsappNumber)) {
            alert('Please enter a valid donor WhatsApp number before sharing.');
            return;
        }

        const text = `ജസാക്കല്ലാഹു ഖൈർ..
അൽ-മഹബ്ബ കുടുംബത്തിന്റെ
ഭാഗമായതിന് ഹൃദയം നിറഞ്ഞ നന്ദി.

അനേകായിരം വിദ്യാർത്ഥി സ്വപ്നങ്ങൾക്ക് വേണ്ടി നിങ്ങൾ നൽകിയ ഈ നിലയ്ക്കാത്ത നന്മയ്ക്ക് പതിൻമടങ്ങ് പ്രതിഫലങ്ങൾ പടച്ചോൻ പകരം നൽകട്ടെ..
ആമീൻ

സംഭാവന റസീപ്റ്റ് (${data.receipt_no || ''})
ഇതിനോടൊപ്പം നൽകുന്നു`;

        const canvas = await generateReceiptCanvas(data);
        
        canvas.toBlob(async (blob) => {
            const file = new File([blob], `receipt_${data.receipt_no || 'donation'}.jpg`, { type: 'image/jpeg' });
            
            // 1. FOR MOBILE: Native Share API
            if (navigator.canShare && navigator.canShare({ files: [file] })) {
                try {
                    try { await navigator.clipboard.writeText(text); } catch(e) {} // Copy text to clipboard so user can paste it
                    await navigator.share({
                        title: 'Donation Receipt',
                        // Omit text to prevent WhatsApp Android bug "Can't send empty message"
                        files: [file]
                    });
                    return; // Mobile sharing successful
                } catch (e) {
                    console.log('Mobile share cancelled or failed', e);
                    return; // Stop execution to prevent Desktop fallback if user cancelled share sheet
                }
            }

            // 2. FOR DESKTOP: Copy to Clipboard & Open WhatsApp
            canvas.toBlob(async (pngBlob) => {
                try {
                    const item = new ClipboardItem({ "image/png": pngBlob });
                    await navigator.clipboard.write([item]);
                    alert("ഓ. ഇമേജ് കോപ്പി ചെയ്യാൻ സാധിച്ചില്ല!\n\nദയവായി ഡൗൺലോഡ് ബട്ടൺ ക്ലിക്ക് ചെയ്തു ഡൗൺലോഡ് ചെയ്യുകയോ അല്ലെങ്കിൽ ആ ഫോണിൽ Long Press ചെയ്തു Copy/Paste ചെയ്യുകയോ ചെയ്യുക.");
                } catch(err) {
                    console.log('Clipboard copy failed', err);
                    // alert("ഇമേജ് കോപ്പി ചെയ്തിട്ടുണ്ട്. വാട്സ്ആപ്പിൽ പോയി Paste ചെയ്യുക.");
                }
                
                // Automatically download as backup
                downloadReceiptPoster(data);

                // Open WhatsApp
                setTimeout(() => {
                    openWhatsApp(whatsappNumber, text);
                }, 500);
                
            }, 'image/png');

        }, 'image/jpeg', 0.95);

    } catch (error) {
        console.error(error);
        alert('Could not share the receipt poster. Please try download.');
    }
}

async function downloadReceiptPoster(data) {
    try {
        const url = await generateReceiptImage(data);
        const link = document.createElement('a');
        link.href = url;
        link.download = `AL_MAHABAH_Receipt_${data.receipt_no || 'donation'}.jpg`;
        link.click();
    } catch (error) {
        alert('Could not generate the receipt poster.');
    }
}

async function downloadReceiptPdf(data) {
    try {
        if (!window.jspdf || !window.jspdf.jsPDF) {
            alert('PDF library is still loading. Please try again.');
            return;
        }

        const imageUrl = await generateReceiptImage(data);
        const { jsPDF } = window.jspdf;
        const doc = new jsPDF({ orientation: 'portrait', unit: 'px', format: [1080, 1350] });
        doc.addImage(imageUrl, 'JPEG', 0, 0, 1080, 1350);
        doc.save(`AL_MAHABAH_Receipt_${data.receipt_no || 'donation'}.pdf`);
    } catch (error) {
        alert('Could not generate the receipt PDF.');
    }
}
