/**
 * TASK-008 : Customer Types donut — palette aligned, SVG dot replaces emoji.
 * Prop signature { data } unchanged.
 */
import { PieChart, Pie, Cell, Tooltip, ResponsiveContainer } from 'recharts';

const COLORS = { new: 'var(--se-blue)', returning: 'var(--se-teal)' };

const CustomerTypesWidget = ({ data }) => {
    if (!data || data.total === 0) {
        return (
            <div className="card h-full">
                <div className="card-header" style={{ padding: '16px 20px' }}>
                    <h3 style={{ margin: 0, fontSize: 16, fontWeight: 700 }}>Customer Types</h3>
                </div>
                <div className="card-content flex items-center justify-center" style={{ height: 260, color: 'var(--se-slate-400)', fontSize: 14 }}>
                    No customer data for this period.
                </div>
            </div>
        );
    }

    const chartData = [
        { name: 'New',       value: data.new_customers,       pct: data.new_pct,       color: '#3B82F6' },
        { name: 'Returning', value: data.returning_customers, pct: data.returning_pct, color: '#0E9594' },
    ].filter(d => d.value > 0);

    return (
        <div className="card h-full">
            <div className="card-header" style={{ padding: '16px 20px' }}>
                <h3 style={{ margin: 0, fontSize: 16, fontWeight: 700, color: 'var(--se-slate-900)' }}>
                    Customer Types
                </h3>
            </div>
            <div className="card-content" style={{ padding: '8px 20px 16px', display: 'flex', alignItems: 'center', gap: 12 }}>
                <div style={{ flex: '0 0 140px', height: 140 }}>
                    <ResponsiveContainer width="100%" height="100%">
                        <PieChart>
                            <Pie data={chartData} cx="50%" cy="50%"
                                innerRadius={40} outerRadius={60}
                                paddingAngle={4} dataKey="value"
                                startAngle={90} endAngle={-270}>
                                {chartData.map((e, i) => <Cell key={i} fill={e.color} strokeWidth={0} />)}
                            </Pie>
                            <Tooltip formatter={(v, n, p) => [`${v} (${p.payload.pct}%)`, n]} />
                        </PieChart>
                    </ResponsiveContainer>
                </div>
                <div style={{ flex: 1, display: 'flex', flexDirection: 'column', gap: 14 }}>
                    {chartData.map(e => (
                        <div key={e.name} style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
                            <span style={{ width: 10, height: 10, borderRadius: '50%', background: e.color, flexShrink: 0 }} />
                            <div>
                                <div style={{ fontSize: 22, fontWeight: 800, color: 'var(--se-slate-900)', lineHeight: 1 }}>{e.value}</div>
                                <div style={{ fontSize: 12, color: 'var(--se-slate-400)' }}>{e.name} ({e.pct}%)</div>
                            </div>
                        </div>
                    ))}
                    <div style={{ fontSize: 12, color: 'var(--se-slate-400)', borderTop: '1px solid var(--se-border)', paddingTop: 8 }}>
                        {data.total} total customers
                    </div>
                </div>
            </div>
        </div>
    );
};

export default CustomerTypesWidget;
