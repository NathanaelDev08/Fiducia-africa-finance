const payrollDataChannel =
    typeof window === 'undefined' || typeof BroadcastChannel === 'undefined'
        ? null
        : new BroadcastChannel('fiducia-payroll-data');

const employeeContractUpdateMessage = 'employee-contract-updated';

export function notifyPayrollDataUpdated() {
    payrollDataChannel?.postMessage(employeeContractUpdateMessage);
}

export function subscribeToPayrollDataUpdates(onUpdate: () => void) {
    if (!payrollDataChannel) return () => {};

    const handleMessage = (event: MessageEvent<unknown>) => {
        if (event.data === employeeContractUpdateMessage) onUpdate();
    };

    payrollDataChannel.addEventListener('message', handleMessage);
    return () => payrollDataChannel.removeEventListener('message', handleMessage);
}
