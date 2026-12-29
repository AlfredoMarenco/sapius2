import { Head } from '@inertiajs/react';
import { History, LayoutTemplate, Mail, Palette, Send } from 'lucide-react';
import { useState } from 'react';
import { Card, CardContent } from '@/components/ui/card';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { EmailGeneratorTab } from './EmailGeneratorTab';
import { HistoryTab } from './HistoryTab';
import { TemplateLibraryTab } from './TemplateLibraryTab';
import type {
    CommunicationCategory,
    CommunicationLogItem,
    CommunicationTemplate,
    CommunicationVisualSetting,
    MailServiceStatus,
    SystemEmailTemplateCandidate,
    TemplateVariableDef,
} from './types';
import { VisualIdentityTab } from './VisualIdentityTab';

interface Props {
    categories: CommunicationCategory[];
    templates: CommunicationTemplate[];
    systemTemplates: SystemEmailTemplateCandidate[];
    visualSettings: CommunicationVisualSetting;
    mailStatus: MailServiceStatus;
    builtInVariables: TemplateVariableDef[];
    initialHistory: CommunicationLogItem[];
}

export default function PredefinedEmails({
    categories: initialCategories,
    templates: initialTemplates,
    systemTemplates = [],
    visualSettings: initialVisualSettings,
    mailStatus,
    builtInVariables,
    initialHistory,
}: Props) {
    const initialParams =
        typeof window !== 'undefined' ? new URLSearchParams(window.location.search) : null;
    const requestedTab = initialParams?.get('tab');
    const initialSystemKey = initialParams?.get('system_key') ?? null;

    const [activeTab, setActiveTab] = useState<'generator' | 'library' | 'visual' | 'history'>(
        requestedTab === 'library' || requestedTab === 'visual' || requestedTab === 'history'
            ? requestedTab
            : 'generator',
    );
    const [categories, setCategories] = useState<CommunicationCategory[]>(initialCategories);
    const [templates, setTemplates] = useState<CommunicationTemplate[]>(initialTemplates);
    const [visualSettings, setVisualSettings] = useState<CommunicationVisualSetting>(initialVisualSettings);

    const [selectedTemplate, setSelectedTemplate] = useState<CommunicationTemplate | null>(null);
    const [loadedLog, setLoadedLog] = useState<CommunicationLogItem | null>(null);
    const [historyStudentFilter, setHistoryStudentFilter] = useState<{ id: number; name: string } | null>(null);
    const [historyRefreshTrigger, setHistoryRefreshTrigger] = useState(0);

    const activeTemplatesCount = templates.filter((t) => t.is_active).length;
    const sentCount = initialHistory.filter((h) => h.status === 'sent').length;
    const draftCount = initialHistory.filter((h) => h.status === 'draft').length;

    return (
        <>
            <Head title="Correos predefinidos — Comunicaciones" />

            <div className="space-y-6 p-4 sm:p-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">Comunicaciones · Correos predefinidos</h1>
                    <p className="text-sm text-muted-foreground">
                        Centraliza la biblioteca de plantillas, identidad visual maestra, personalización y envío institucional a alumnos.
                    </p>
                </div>

                {/* KPIs */}
                <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                    <Card>
                        <CardContent className="pt-5">
                            <div className="text-xs text-muted-foreground">Plantillas activas</div>
                            <div className="mt-1 text-2xl font-bold">{activeTemplatesCount}</div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="pt-5">
                            <div className="text-xs text-muted-foreground">Categorías</div>
                            <div className="mt-1 text-2xl font-bold">{categories.length}</div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="pt-5">
                            <div className="text-xs text-muted-foreground">Correos enviados</div>
                            <div className="mt-1 text-2xl font-bold">{sentCount}</div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="pt-5">
                            <div className="text-xs text-muted-foreground">Borradores</div>
                            <div className="mt-1 text-2xl font-bold">{draftCount}</div>
                        </CardContent>
                    </Card>
                </div>

                <Tabs value={activeTab} onValueChange={(v) => setActiveTab(v as typeof activeTab)}>
                    <TabsList className="flex h-auto flex-wrap justify-start gap-1">
                        <TabsTrigger value="generator" className="gap-1.5">
                            <Send className="h-4 w-4" />
                            Generador de correos
                        </TabsTrigger>
                        <TabsTrigger value="library" className="gap-1.5">
                            <LayoutTemplate className="h-4 w-4" />
                            Biblioteca de plantillas
                        </TabsTrigger>
                        <TabsTrigger value="visual" className="gap-1.5">
                            <Palette className="h-4 w-4" />
                            Identidad visual
                        </TabsTrigger>
                        <TabsTrigger value="history" className="gap-1.5">
                            <History className="h-4 w-4" />
                            Historial
                        </TabsTrigger>
                    </TabsList>

                    <TabsContent value="generator" className="mt-4">
                        <EmailGeneratorTab
                            templates={templates}
                            systemTemplates={systemTemplates}
                            initialSystemKey={initialSystemKey}
                            visualSettings={visualSettings}
                            mailStatus={mailStatus}
                            builtInVariables={builtInVariables}
                            selectedTemplate={selectedTemplate}
                            loadedLog={loadedLog}
                            onViewStudentHistory={(id, name) => {
                                setHistoryStudentFilter({ id, name });
                                setActiveTab('history');
                            }}
                            onHistoryUpdated={() => setHistoryRefreshTrigger((n) => n + 1)}
                        />
                    </TabsContent>

                    <TabsContent value="library" className="mt-4">
                        <TemplateLibraryTab
                            categories={categories}
                            templates={templates}
                            systemTemplates={systemTemplates}
                            builtInVariables={builtInVariables}
                            visualSettings={visualSettings}
                            onCategoriesChange={setCategories}
                            onTemplatesChange={setTemplates}
                            onUseTemplate={(tpl) => {
                                setSelectedTemplate({ ...tpl });
                                setActiveTab('generator');
                            }}
                        />
                    </TabsContent>

                    <TabsContent value="visual" className="mt-4">
                        <VisualIdentityTab
                            visualSettings={visualSettings}
                            onUpdated={setVisualSettings}
                        />
                    </TabsContent>

                    <TabsContent value="history" className="mt-4">
                        <HistoryTab
                            initialHistory={initialHistory}
                            studentFilter={historyStudentFilter}
                            refreshTrigger={historyRefreshTrigger}
                            onClearStudentFilter={() => setHistoryStudentFilter(null)}
                            onSelectStudentFilter={(id, name) => setHistoryStudentFilter({ id, name })}
                            onLoadInGenerator={(log) => {
                                setLoadedLog({ ...log });
                                setActiveTab('generator');
                            }}
                        />
                    </TabsContent>
                </Tabs>
            </div>
        </>
    );
}

PredefinedEmails.layout = {
    breadcrumbs: [
        { title: 'Admin', href: '/admin' },
        { title: 'Comunicaciones', href: '/admin/comunicaciones/correos-predefinidos' },
        { title: 'Correos predefinidos', href: '/admin/comunicaciones/correos-predefinidos' },
    ],
};
