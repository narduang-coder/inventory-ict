(function (global) {
    function openPrintWindow(features) {
        return global.open('', '_blank', features || 'width=1000,height=800');
    }

    function escapePrintHtml(value) {
        const element = document.createElement('div');
        element.textContent = String(value == null ? '' : value);
        return element.innerHTML;
    }

    function printCurrentWindow(options) {
        const settings = options || {};
        if (settings.closeAfterPrint) {
            global.addEventListener('afterprint', function closePrintedWindow() {
                global.removeEventListener('afterprint', closePrintedWindow);
                global.close();
            }, { once: true });
        }
        global.focus();
        global.print();
    }

    function printExistingWindow(printWindow, options) {
        if (!printWindow || printWindow.closed) {
            return false;
        }

        const settings = options || {};
        if (settings.closeAfterPrint) {
            printWindow.addEventListener('afterprint', function closePrintedWindow() {
                printWindow.close();
            }, { once: true });
        }
        printWindow.focus();
        printWindow.print();
        return true;
    }

    function writePrintWindow(printWindow, html, options) {
        if (!printWindow || printWindow.closed) {
            return null;
        }

        const settings = options || {};
        printWindow.addEventListener('load', function printLoadedDocument() {
            printExistingWindow(printWindow, settings);
        }, { once: true });
        printWindow.document.open();
        printWindow.document.write(String(html));
        printWindow.document.close();
        return printWindow;
    }

    function printHtmlDocument(html, options) {
        const settings = options || {};
        const printWindow = settings.window || openPrintWindow(settings.features);
        if (!printWindow) {
            return null;
        }
        return writePrintWindow(printWindow, html, settings);
    }

    async function fetchAndPrintReport(url, options) {
        const settings = options || {};
        const printWindow = settings.window || openPrintWindow(settings.features);
        if (!printWindow) {
            throw new Error('Print window was blocked');
        }

        try {
            const response = await fetch(url);
            if (!response.ok) {
                throw new Error('Unable to load print report');
            }
            return writePrintWindow(printWindow, await response.text(), settings);
        } catch (error) {
            if (!printWindow.closed) {
                printWindow.close();
            }
            throw error;
        }
    }

    global.openPrintWindow = openPrintWindow;
    global.escapePrintHtml = escapePrintHtml;
    global.printCurrentWindow = printCurrentWindow;
    global.printExistingWindow = printExistingWindow;
    global.writePrintWindow = writePrintWindow;
    global.printHtmlDocument = printHtmlDocument;
    global.fetchAndPrintReport = fetchAndPrintReport;

    function initializeAutoPrint() {
        const body = document.body;
        if (!body || body.dataset.printOnLoad !== 'true') {
            return;
        }
        printCurrentWindow({ closeAfterPrint: body.dataset.closeAfterPrint === 'true' });
    }

    if (document.readyState === 'complete') {
        initializeAutoPrint();
    } else {
        global.addEventListener('load', initializeAutoPrint, { once: true });
    }
})(window);
