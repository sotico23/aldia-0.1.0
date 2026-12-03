import { Head, Link } from '@inertiajs/react';
import { BookOpen, Star, Users, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { commercialGuides } from '@/routes/lms/courses';

interface Course {
    id: number;
    title: string;
    slug: string;
    description: string;
    price: string;
    cover_image: string | null;
    instructor: {
        name: string;
    };
}

export default function Index({ courses }: { courses: Course[] }) {
    return (
        <AppLayout
            breadcrumbs={[{ title: 'Catálogo de Cursos', href: '/cursos' }]}
        >
            <Head title="Cursos de Programación | LMS" />

            <div className="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8 w-full min-w-0">
                <div className="mb-16 text-center">
                    <h1 className="text-4xl font-extrabold tracking-tight text-slate-900 sm:text-5xl dark:text-white">
                        Aprende de los mejores instructores
                    </h1>
                    <p className="mt-4 text-xl text-slate-500 dark:text-slate-400">
                        Cursos prácticos para desarrolladores modernos.
                    </p>
                </div>

                <section
                    className="mb-8 flex flex-wrap items-center justify-between gap-4 rounded-2xl border bg-card p-5 sm:p-6"
                    aria-labelledby="guias-comerciales"
                >
                    <div>
                        <h2 id="guias-comerciales" className="text-xl font-semibold">
                            Guías rápidas de la plataforma
                        </h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Recorre los módulos con vistas de ejemplo y ejercicios breves.
                        </p>
                    </div>
                    <Button asChild className="w-full sm:w-auto">
                        <Link href={commercialGuides()}>
                            Ver guías <ChevronRight aria-hidden="true" />
                        </Link>
                    </Button>
                </section>

                <div className="grid grid-cols-1 gap-x-6 gap-y-10 sm:grid-cols-2 lg:grid-cols-3 xl:gap-x-8">
                    {courses.map((course) => (
                        <div
                            key={course.id}
                            className="group relative flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm transition-all hover:shadow-md dark:border-slate-800 dark:bg-slate-900"
                        >
                            <div className="aspect-video overflow-hidden bg-slate-100 dark:bg-slate-800">
                                {course.cover_image ? (
                                    <img
                                        src={`/storage/${course.cover_image}`}
                                        alt={course.title}
                                        className="h-full w-full object-cover transition-transform group-hover:scale-105"
                                    />
                                ) : (
                                    <div className="flex h-full items-center justify-center">
                                        <BookOpen className="h-12 w-12 text-slate-300" />
                                    </div>
                                )}
                            </div>
                            <div className="flex flex-1 flex-col p-6">
                                <div className="mb-3 flex items-center justify-between">
                                    <span className="inline-flex items-center rounded-lg border border-emerald-100 bg-emerald-50 px-2 py-1 text-[10px] font-bold tracking-tighter text-emerald-700 uppercase dark:border-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-400">
                                        Desarrollo Web
                                    </span>
                                    <div className="text-sm font-bold text-slate-900 dark:text-white">
                                        {course.price === '0.00' ? (
                                            <span className="text-green-600 dark:text-green-400">
                                                Gratis
                                            </span>
                                        ) : (
                                            `$${course.price}`
                                        )}
                                    </div>
                                </div>
                                <h3 className="mb-2 text-xl leading-tight font-bold text-slate-900 transition-colors group-hover:text-emerald-600 dark:text-white">
                                    <Link href={`/cursos/${course.slug}`}>
                                        {course.title}
                                    </Link>
                                </h3>
                                <p className="mb-4 line-clamp-2 text-sm text-slate-500 dark:text-slate-400">
                                    {course.description}
                                </p>

                                <div className="mt-auto flex flex-col gap-4 pt-4">
                                    <Button
                                        asChild
                                        variant="outline"
                                        className="w-full rounded-xl border-slate-200 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/50"
                                    >
                                        <Link href={`/cursos/${course.slug}`}>
                                            Ver detalles
                                            <ChevronRight className="ml-2 h-4 w-4" />
                                        </Link>
                                    </Button>
                                    <div className="flex items-center space-x-2">
                                        <div className="flex h-6 w-6 items-center justify-center rounded-full bg-slate-200 dark:bg-slate-700">
                                            <span className="text-[10px] font-bold">
                                                {course.instructor.name[0]}
                                            </span>
                                        </div>
                                        <span className="text-xs text-slate-600 dark:text-slate-400">
                                            {course.instructor.name}
                                        </span>
                                    </div>
                                    <div className="flex items-center space-x-3 text-xs text-slate-500">
                                        <span className="flex items-center">
                                            <Star className="mr-1 h-3 w-3 fill-yellow-500 text-yellow-500" />{' '}
                                            4.9
                                        </span>
                                        <span className="flex items-center">
                                            <Users className="mr-1 h-3 w-3" />{' '}
                                            120
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    ))}
                </div>

                {courses.length === 0 && (
                    <div className="rounded-3xl border-2 border-dashed border-slate-200 py-20 text-center dark:border-slate-800">
                        <BookOpen className="mx-auto h-12 w-12 text-slate-400" />
                        <h3 className="mt-2 text-sm font-semibold text-slate-900 dark:text-white">
                            Aún no hay cursos
                        </h3>
                        <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">
                            ¡Vuelve pronto para ver las novedades!
                        </p>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
