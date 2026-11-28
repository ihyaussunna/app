/**
 * AL MAHABAH – Fund Collection Management System
 * Core Payment Allocation Engine
 * 
 * Implements:
 * 1. Mode A: FIFO (First In, First Out) Allocation (June -> March)
 * 2. Mode B: Manual Month Selection Allocation
 * 3. Unallocated Donor Credit Ledger tracking
 * 4. Invariant and balance validations
 */

export interface MonthDue {
  id: string;
  donorId: string;
  academicYearId: string;
  monthIndex: number; // 1 = June, 2 = July, ..., 10 = March
  monthName: string;
  dueAmount: number;
  paidAmount: number;
  balanceAmount: number;
  status: 'PENDING' | 'PARTIAL' | 'PAID';
}

export interface MonthAllocation {
  dueId: string;
  monthName: string;
  monthIndex: number;
  allocatedAmount: number;
  previousBalance: number;
  newBalance: number;
  statusAfter: 'PENDING' | 'PARTIAL' | 'PAID';
}

export interface AllocationResult {
  paymentAmount: number;
  totalAllocated: number;
  unallocatedCredit: number;
  allocations: MonthAllocation[];
  updatedDues: MonthDue[];
  mode: 'FIFO' | 'MANUAL';
}

/**
 * Standard 10-Month Academic Year Cycle
 */
export const ACADEMIC_MONTHS = [
  { index: 1, name: 'June' },
  { index: 2, name: 'July' },
  { index: 3, name: 'August' },
  { index: 4, name: 'September' },
  { index: 5, name: 'October' },
  { index: 6, name: 'November' },
  { index: 7, name: 'December' },
  { index: 8, name: 'January' },
  { index: 9, name: 'February' },
  { index: 10, name: 'March' },
] as const;

/**
 * Validates basic monetary values (non-negative, finite numbers rounded to 2 decimal places)
 */
export function sanitizeCurrency(amount: number): number {
  if (typeof amount !== 'number' || isNaN(amount) || !isFinite(amount) || amount < 0) {
    throw new Error(`Invalid monetary amount: ${amount}`);
  }
  return Math.round((amount + Number.EPSILON) * 100) / 100;
}

/**
 * Mode A: FIFO Allocation Engine
 * Automatically distributes the payment amount to the oldest outstanding months first.
 */
export function allocateFIFO(dues: MonthDue[], rawPaymentAmount: number): AllocationResult {
  const paymentAmount = sanitizeCurrency(rawPaymentAmount);
  if (paymentAmount <= 0) {
    throw new Error('Payment amount must be greater than zero.');
  }

  // Clone dues and sort by monthIndex ascending (June -> March)
  const sortedDues: MonthDue[] = dues.map(d => ({ ...d })).sort((a, b) => a.monthIndex - b.monthIndex);

  let remainingPayment = paymentAmount;
  const allocations: MonthAllocation[] = [];

  for (const due of sortedDues) {
    if (remainingPayment <= 0) break;

    const currentBalance = sanitizeCurrency(due.balanceAmount);
    if (currentBalance <= 0) continue; // Already paid

    const allocAmount = Math.min(remainingPayment, currentBalance);
    const newPaid = sanitizeCurrency(due.paidAmount + allocAmount);
    const newBalance = sanitizeCurrency(due.dueAmount - newPaid);

    due.paidAmount = newPaid;
    due.balanceAmount = newBalance;
    due.status = newBalance === 0 ? 'PAID' : 'PARTIAL';

    allocations.push({
      dueId: due.id,
      monthName: due.monthName,
      monthIndex: due.monthIndex,
      allocatedAmount: allocAmount,
      previousBalance: currentBalance,
      newBalance: newBalance,
      statusAfter: due.status,
    });

    remainingPayment = sanitizeCurrency(remainingPayment - allocAmount);
  }

  const totalAllocated = sanitizeCurrency(paymentAmount - remainingPayment);
  const unallocatedCredit = sanitizeCurrency(remainingPayment);

  // Invariant verification
  if (sanitizeCurrency(totalAllocated + unallocatedCredit) !== paymentAmount) {
    throw new Error('Financial Invariant Failure: Total Allocated + Credit does not equal Payment Amount.');
  }

  return {
    paymentAmount,
    totalAllocated,
    unallocatedCredit,
    allocations,
    updatedDues: sortedDues,
    mode: 'FIFO',
  };
}

/**
 * Mode B: Manual Month Selection Allocation
 * Allows user to specify exact allocation amounts for specific months.
 */
export function allocateManual(
  dues: MonthDue[],
  manualAllocations: Array<{ dueId: string; amount: number }>,
  rawPaymentAmount: number
): AllocationResult {
  const paymentAmount = sanitizeCurrency(rawPaymentAmount);
  if (paymentAmount <= 0) {
    throw new Error('Payment amount must be greater than zero.');
  }

  const duesMap = new Map<string, MonthDue>();
  dues.forEach(d => duesMap.set(d.id, { ...d }));

  const allocations: MonthAllocation[] = [];
  let allocatedSum = 0;

  for (const item of manualAllocations) {
    const itemAmount = sanitizeCurrency(item.amount);
    if (itemAmount <= 0) continue;

    const due = duesMap.get(item.dueId);
    if (!due) {
      throw new Error(`Invalid Allocation Target: Due ID ${item.dueId} does not exist for this donor.`);
    }

    const currentBalance = sanitizeCurrency(due.balanceAmount);
    if (itemAmount > currentBalance) {
      throw new Error(
        `Allocation Exceeds Balance: Cannot allocate ₹${itemAmount} to ${due.monthName} (Outstanding balance: ₹${currentBalance}).`
      );
    }

    allocatedSum = sanitizeCurrency(allocatedSum + itemAmount);
    if (allocatedSum > paymentAmount) {
      throw new Error(
        `Allocation Exceeds Payment: Sum of manual allocations (₹${allocatedSum}) exceeds payment amount of ₹${paymentAmount}.`
      );
    }

    const newPaid = sanitizeCurrency(due.paidAmount + itemAmount);
    const newBalance = sanitizeCurrency(due.dueAmount - newPaid);

    due.paidAmount = newPaid;
    due.balanceAmount = newBalance;
    due.status = newBalance === 0 ? 'PAID' : 'PARTIAL';

    allocations.push({
      dueId: due.id,
      monthName: due.monthName,
      monthIndex: due.monthIndex,
      allocatedAmount: itemAmount,
      previousBalance: currentBalance,
      newBalance: newBalance,
      statusAfter: due.status,
    });
  }

  const unallocatedCredit = sanitizeCurrency(paymentAmount - allocatedSum);

  return {
    paymentAmount,
    totalAllocated: allocatedSum,
    unallocatedCredit,
    allocations,
    updatedDues: Array.from(duesMap.values()),
    mode: 'MANUAL',
  };
}
